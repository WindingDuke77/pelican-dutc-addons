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
 * The old panel's trash: deleting in the file manager moves things to /.trash/<slot>/<name> on the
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
     * @param  array<File|string>  $files  files in $directory; a string is treated as a folder name
     * @return int how many went to the trash
     */
    public function moveToTrash(Server $server, string $directory, array $files, ?User $user = null): int
    {
        $daemon = $this->daemon($server);
        $moved = 0;

        foreach ($files as $file) {
            $name = $file instanceof File ? $file->name : (string) $file;
            $from = ltrim(join_paths($directory, $name), '/');

            if ($from === '' || $name === '' || str_contains($name, '/')) {
                throw new RuntimeException('That name cannot be moved to the trash.');
            }

            // Deleting the trash itself, or something inside it, is for good.
            if ($from === self::ROOT || str_starts_with($from, self::ROOT . '/')) {
                $daemon->deleteFiles($directory, [$name]);
                unset($this->rootReady[$server->id]);

                // Forget the items whose files just went, so the Trash page does not offer them.
                $slot = explode('/', $from)[1] ?? null;
                TrashItem::query()->where('server_id', $server->id)
                    ->when($slot !== null, fn ($query) => $query->where('slot', $slot))
                    ->delete();

                continue;
            }

            // original_path holds 1024 characters; refuse before moving, so no file sits in the trash without a record.
            if (mb_strlen('/' . $from) > 1024) {
                throw new RuntimeException('That path is too long for the trash. Rename a folder above it to something shorter first.');
            }

            $slot = Str::lower((string) Str::ulid());
            $this->ensureRoot($server, $daemon);
            $daemon->createDirectory($slot, '/' . self::ROOT);
            $daemon->renameFiles('/', [['from' => $from, 'to' => self::ROOT . "/$slot/$name"]]);

            TrashItem::query()->create([
                'server_id' => $server->id,
                'user_id' => $user?->id,
                'original_path' => '/' . $from,
                'slot' => $slot,
                'name' => $name,
                'is_directory' => $file instanceof File ? (bool) $file->is_directory : true,
                'size' => $file instanceof File && !$file->is_directory ? (int) $file->size : 0,
                'expires_at' => now()->addDays(self::days()),
            ]);

            $moved++;
        }

        return $moved;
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
        $daemon->deleteFiles('/' . self::ROOT, [$item->slot]);
        $item->delete();
    }

    public function destroy(TrashItem $item): void
    {
        $this->daemon($item->server)->deleteFiles('/' . self::ROOT, [$item->slot]);
        $item->delete();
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
