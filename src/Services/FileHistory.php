<?php

namespace WindingDuke77\DutcFiles\Services;

use App\Exceptions\Http\Server\FileSizeTooLargeException;
use App\Exceptions\Repository\FileNotEditableException;
use App\Models\Server;
use App\Models\User;
use App\Repositories\Daemon\DaemonFileRepository;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use WindingDuke77\DutcFiles\Models\FileVersion;

/** File history: keeps what a file held before the editor saved over it, the last few per file, in the panel database. */
class FileHistory
{
    public const KEEP = 10;

    public const MAX_BYTES = 1024 * 1024;

    /** One spelling per file: the editor and the other pages pass paths with and without a leading slash. */
    public static function key(string $path): string
    {
        return '/' . trim((string) preg_replace('#/+#', '/', $path), '/');
    }

    /** Whether $old is worth a version: it holds something, changes, is new to the history, is text and is small enough. */
    public static function worthKeeping(string $path, string $old, string $replacement, ?string $newest): bool
    {
        return $old !== '' && $old !== $replacement && $old !== $newest
            && strlen($old) <= self::MAX_BYTES
            && !str_contains($old, "\0") // binary, and PostgreSQL text cannot hold it
            && mb_strlen($path) <= 700; // the path column's size
    }

    /** @param  array<int, int>  $idsNewestFirst  @return array<int, int> the ids past the newest KEEP */
    public static function overflow(array $idsNewestFirst): array
    {
        return array_slice($idsNewestFirst, self::KEEP);
    }

    /** @return Collection<int, FileVersion> newest first, without the content */
    public function versions(Server $server, string $path): Collection
    {
        return $this->query($server, $path)->with('user:id,username')->orderByDesc('id')->get(['id', 'user_id', 'size', 'created_at']);
    }

    public function find(Server $server, string $path, int $id): ?FileVersion
    {
        return $this->query($server, $path)->find($id);
    }

    /**
     * Keeps what the file holds now, before $replacement is written over it. A file that is gone, too big or a folder
     * has nothing to keep; a node that does not answer throws.
     */
    public function keepCurrent(Server $server, string $path, ?User $user, string $replacement): void
    {
        try {
            $old = (string) (new DaemonFileRepository())->setServer($server)->getContent($path, self::MAX_BYTES);
        } catch (FileSizeTooLargeException|FileNotFoundException|FileNotEditableException) {
            return;
        }

        // The editor shows and saves files as UTF-8 this way, so the version is what the editor showed.
        $old = convert_to_utf8($old);
        $newest = $this->query($server, $path)->orderByDesc('id')->value('content');
        if (!self::worthKeeping(self::key($path), $old, $replacement, $newest)) {
            return;
        }

        FileVersion::query()->create([
            'server_id' => $server->id,
            'user_id' => $user?->id,
            'path' => self::key($path),
            'content' => $old,
            'size' => strlen($old),
        ]);

        $ids = $this->query($server, $path)->orderByDesc('id')->pluck('id')->all();
        if ($extra = self::overflow($ids)) {
            FileVersion::query()->whereIn('id', $extra)->delete();
        }
    }

    /** Writes $version back to the file, after keeping what the file holds now. */
    public function restore(Server $server, string $path, FileVersion $version, ?User $user): void
    {
        $this->keepCurrent($server, $path, $user, $version->content);
        (new DaemonFileRepository())->setServer($server)->putContent($path, $version->content);
    }

    /** @return Builder<FileVersion> */
    private function query(Server $server, string $path): Builder
    {
        return FileVersion::query()->where('server_id', $server->id)->where('path', self::key($path));
    }
}
