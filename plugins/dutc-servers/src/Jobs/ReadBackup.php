<?php

namespace WindingDuke77\DutcServers\Jobs;

use App\Exceptions\DisplayException;
use App\Models\Backup;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Throwable;
use WindingDuke77\DutcServers\Backups\BackupFiles;

/** Lists a backup's files on the queue, as reading a big archive takes longer than a page request may. */
class ReadBackup implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** Seconds a backup may take to read, or a file to restore. */
    public const TIMEOUT = 3600;

    public int $tries = 1;

    public int $timeout = self::TIMEOUT;

    public function __construct(public int $backupId, public int $userId) {}

    public function handle(): void
    {
        $backup = Backup::query()->with('backupHost')->find($this->backupId);
        $user = User::query()->find($this->userId);
        if (!$backup || !$user) {
            return;
        }

        $key = BackupFiles::cacheKey($backup);

        try {
            // A backup never changes, so its listing is kept for a week.
            Cache::put($key, BackupFiles::index(BackupFiles::open($backup, $user)->entries(), (int) config('dutc-servers.explorer.max_entries', 100000)), now()->addWeek());
        } catch (Throwable $exception) {
            if (!$exception instanceof DisplayException) {
                report($exception);
            }

            // Kept a minute, so a reload after that tries again.
            Cache::put("$key.error", $exception instanceof DisplayException ? $exception->getMessage() : 'The backup could not be downloaded or read.', 60);
        } finally {
            Cache::forget("$key.reading");
        }
    }
}
