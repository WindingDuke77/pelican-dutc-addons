<?php

namespace WindingDuke77\DutcFiles\Services;

use App\Models\File;
use App\Models\Server;
use App\Models\User;
use App\Repositories\Daemon\DaemonFileRepository;
use Illuminate\Support\Str;
use WindingDuke77\DutcFiles\Models\TrashItem;
use RuntimeException;
use Throwable;

/**
 * The old panel's trash: deleting in the file manager moves things to /.dutc-trash/<slot>/<name> on the
 * server and they are removed for good after days() days. Everything goes through Wings, so disk limits apply.
 * shortcut: files deleted over SFTP bypass this (Wings deletes them directly), say so if anyone asks.
 */
final class Trash
{
    /** How long deleted files wait, set in Admin, Plugins, DUTC Files, Settings (1 to 90 days, 7 by default). */
    public static function days(): int
    {
        return max(1, min(90, (int) config('dutc-files.trash_days', 7)));
    }

    // A name no game or user is likely to have already, since Empty trash removes the whole folder.
    public const ROOT = '.dutc-trash';

    /** @var array<int, true> servers whose trash folder is known to exist, so a bulk delete lists the root once */
    private array $rootReady = [];

    /**
     * Moves the files in one batch: one new slot folder and one rename call to Wings, however many files.
     * Files deleted together share their slot; names in one folder are unique, so they cannot clash there.
     *
     * @param  array<File|string>  $files  files in $directory; a string is treated as a folder name
     * @return int how many went to the trash
     */
    public function moveToTrash(Server $server, string $directory, array $files, ?User $user = null): int
    {
        $slot = Str::lower((string) Str::ulid());
        $moves = [];
        $records = [];
        $inTrash = [];

        // Check every name first, so a refusal moves nothing.
        foreach ($files as $file) {
            $name = $file instanceof File ? $file->name : (string) $file;
            $from = ltrim(join_paths($directory, $name), '/');

            if ($from === '' || $name === '' || str_contains($name, '/')) {
                throw new RuntimeException('That name cannot be moved to the trash.');
            }

            // Deleting the trash itself, or something inside it, is for good.
            if ($from === self::ROOT || str_starts_with($from, self::ROOT . '/')) {
                $inTrash[] = $name;

                continue;
            }

            // original_path holds 1024 characters; refuse before moving, so no file sits in the trash without a record.
            if (mb_strlen('/' . $from) > 1024) {
                throw new RuntimeException("The path of {$name} is too long for the trash. Rename a folder above it to something shorter first.");
            }

            $moves[] = ['from' => $from, 'to' => self::ROOT . "/$slot/$name"];
            $records[$name] = [
                'server_id' => $server->id,
                'user_id' => $user?->id,
                'original_path' => '/' . $from,
                'slot' => $slot,
                'name' => $name,
                'is_directory' => $file instanceof File ? (bool) $file->is_directory : true,
                'size' => $file instanceof File && !$file->is_directory ? (int) $file->size : 0,
                'expires_at' => now()->addDays(self::days()),
            ];
        }

        if ($inTrash) {
            $this->deleteForGood($server, $directory, $inTrash);
        }

        if (!$moves) {
            return 0;
        }

        $daemon = $this->daemon($server);
        $this->ensureRoot($server, $daemon);
        $daemon->createDirectory($slot, '/' . self::ROOT);

        try {
            $daemon->renameFiles('/', $moves);
        } catch (Throwable $exception) {
            // Wings moves the batch in parallel, so some may have gone before the error. Record those, or they would sit
            // in the trash folder unlisted and never be cleaned.
            try {
                $arrived = collect($this->listing($daemon, '/' . self::ROOT . "/$slot"))->pluck('name')->all();
            } catch (Throwable) {
                $arrived = [];
            }
            $records = array_intersect_key($records, array_flip($arrived));
            array_map(fn (array $record) => TrashItem::query()->create($record), $records);

            throw new RuntimeException(($records ? count($records) . ' of ' . count($moves) . ' went to the trash, then it stopped: ' : 'Nothing was moved: ') . $exception->getMessage(), previous: $exception);
        }

        array_map(fn (array $record) => TrashItem::query()->create($record), $records);

        return count($moves);
    }

    /**
     * Deletes the files for good in one call. Anything inside the trash also loses its record, so the Trash page and
     * the hourly clean-up stay in step with the folder.
     *
     * @param  string[]  $names  files in $directory
     */
    public function deleteForGood(Server $server, string $directory, array $names): void
    {
        $this->daemon($server)->deleteFiles($directory, $names);

        foreach ($names as $name) {
            $match = self::recordsAt(join_paths($directory, $name));
            if ($match === null) {
                continue;
            }

            unset($this->rootReady[$server->id]);
            // Names are compared in PHP: the name column is case-insensitive on MySQL, the server's disk is not.
            TrashItem::query()->where('server_id', $server->id)
                ->when($match, fn ($query) => $query->where('slot', $match[0]))
                ->get()
                ->filter(fn (TrashItem $item) => !isset($match[1]) || $item->name === $match[1])
                ->each->delete();
        }
    }

    /**
     * Which trash records go when this path is deleted: null for none (outside the trash, or something inside an item),
     * [] for all (the trash folder itself), [slot] for a whole slot, [slot, name] for one item.
     *
     * @return array{0?: string, 1?: string}|null
     */
    public static function recordsAt(string $path): ?array
    {
        $parts = array_values(array_filter(explode('/', $path), fn (string $part) => $part !== ''));

        if (($parts[0] ?? null) !== self::ROOT || count($parts) > 3) {
            return null;
        }

        return array_slice($parts, 1);
    }

    public function restore(TrashItem $item): void
    {
        $daemon = $this->daemon($item->server);
        $parent = dirname($item->original_path);

        try {
            $siblings = $this->listing($daemon, $parent);
        } catch (Throwable) {
            throw new RuntimeException("The folder it was in, {$parent}, no longer exists. Create it again, then restore.");
        }

        $taken = collect($siblings)->pluck('name')->contains($item->name);
        if ($taken) {
            throw new RuntimeException("Something called {$item->name} is already in {$parent}. Rename or move it first.");
        }

        $daemon->renameFiles('/', [[
            'from' => self::ROOT . "/{$item->slot}/{$item->name}",
            'to' => ltrim($item->original_path, '/'),
        ]]);
        if (!$this->sharesSlot($item)) {
            $daemon->deleteFiles('/' . self::ROOT, [$item->slot]);
        }
        $item->delete();
    }

    public function destroy(TrashItem $item): void
    {
        // The slot folder goes with its last item.
        $this->sharesSlot($item)
            ? $this->daemon($item->server)->deleteFiles('/' . self::ROOT . "/{$item->slot}", [$item->name])
            : $this->daemon($item->server)->deleteFiles('/' . self::ROOT, [$item->slot]);
        $item->delete();
    }

    /** Files deleted together share a slot folder; items from before 2.0.0 each have their own. */
    private function sharesSlot(TrashItem $item): bool
    {
        return TrashItem::query()->where('server_id', $item->server_id)->where('slot', $item->slot)->whereKeyNot($item->getKey())->exists();
    }

    public function empty(Server $server): int
    {
        $count = TrashItem::query()->where('server_id', $server->id)->count();

        // Removing the whole folder also clears anything left behind by hand.
        $this->daemon($server)->deleteFiles('/', [self::ROOT]);
        unset($this->rootReady[$server->id]);
        TrashItem::query()->where('server_id', $server->id)->delete();

        return $count;
    }

    /** Run hourly by the scheduler. One unreachable server does not stop the others. */
    public function purgeExpired(): int
    {
        $purged = 0;

        TrashItem::query()->with('server.node')->where('expires_at', '<', now())->chunkById(100, function ($items) use (&$purged) {
            foreach ($items as $item) {
                try {
                    $this->destroy($item);
                    $purged++;
                } catch (Throwable $exception) {
                    report($exception);
                }
            }
        });

        return $purged;
    }

    /** @return array{0: int, 1: int} item count and total bytes */
    public function summary(Server $server): array
    {
        $query = TrashItem::query()->where('server_id', $server->id);

        return [(clone $query)->count(), (int) (clone $query)->sum('size')];
    }

    private function ensureRoot(Server $server, DaemonFileRepository $daemon): void
    {
        if (isset($this->rootReady[$server->id])) {
            return;
        }

        $exists = collect($this->listing($daemon, '/'))->contains(fn (array $entry) => ($entry['name'] ?? null) === self::ROOT);

        if (!$exists) {
            $daemon->createDirectory(self::ROOT, '/');
        }

        $this->rootReady[$server->id] = true;
    }

    /** @return array<int, array<string, mixed>> */
    private function listing(DaemonFileRepository $daemon, string $path): array
    {
        $entries = $daemon->getDirectory($path);

        return is_array($entries) ? $entries : [];
    }

    private function daemon(Server $server): DaemonFileRepository
    {
        return (new DaemonFileRepository())->setServer($server);
    }
}
