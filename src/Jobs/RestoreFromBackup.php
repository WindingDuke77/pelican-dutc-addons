<?php

namespace WindingDuke77\DutcServers\Jobs;

use App\Exceptions\DisplayException;
use App\Models\Backup;
use App\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;
use WindingDuke77\DutcServers\Backups\BackupFiles;

/** Restores one file or folder from a backup on the queue, and tells the user in their notifications when it is done. */
class RestoreFromBackup implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = ReadBackup::TIMEOUT;

    public function __construct(public int $backupId, public int $userId, public string $source, public string $folder, public bool $replace) {}

    public function handle(): void
    {
        $backup = Backup::query()->with(['backupHost', 'server'])->find($this->backupId);
        $user = User::query()->find($this->userId);
        if (!$backup?->server || !$user) {
            return;
        }

        $name = basename($this->source);

        try {
            BackupFiles::restore($backup, $user, $this->source, $this->folder, $this->replace);
        } catch (Throwable $exception) {
            if (!$exception instanceof DisplayException) {
                report($exception);
            }

            Notification::make()
                ->title("$name was not restored")
                ->body($exception instanceof DisplayException ? $exception->getMessage() : 'The backup could not be read or the files could not be written. The live files were not changed.')
                ->danger()
                ->sendToDatabase($user);

            return;
        }

        Notification::make()
            ->title("Restored $name")
            ->body("From the {$backup->name} backup into /" . BackupFiles::clean("{$this->folder}/$name") . " on {$backup->server->name}.")
            ->success()
            ->sendToDatabase($user);
    }
}
