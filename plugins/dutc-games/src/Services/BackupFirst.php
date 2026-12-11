<?php

namespace WindingDuke77\DutcGames\Services;

use App\Enums\SubuserPermission;
use App\Exceptions\DisplayException;
use App\Facades\Activity;
use App\Models\Server;
use App\Services\Backups\InitiateBackupService;
use Filament\Forms\Components\Checkbox;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * "Make a backup first" before a mod install or update, started by Pelican's own backup service as its Backups page
 * does. Wings makes the backup in the background; the change waits for it, see make().
 */
final class BackupFirst
{
    public const HINT = 'Uses one backup slot. The change waits for the backup to finish.';

    /** Why a backup cannot be made now, or null when it can. $used counts backups as Pelican's limit does: all but failed ones. */
    public static function refusal(bool $mayCreate, int $limit, int $used): ?string
    {
        return match (true) {
            !$mayCreate => 'You do not have permission to make backups on this server.',
            $limit <= 0 => 'This server has no backup slots.',
            $used >= $limit => "All $limit backup slots are in use. Delete an old backup to make room.",
            default => null,
        };
    }

    public static function refusalFor(Server $server): ?string
    {
        return self::refusal(
            (bool) user()?->can(SubuserPermission::BackupCreate, $server),
            (int) $server->backup_limit,
            $server->backups()->nonFailed()->count(),
        );
    }

    /** The setting is on, and this user could back up this server when a slot is free. */
    public static function offered(?Server $server): bool
    {
        return $server && config('dutc-games.backup_first') && $server->backup_limit > 0
            && user()?->can(SubuserPermission::BackupCreate, $server);
    }

    /** The checkbox for an action's form: ticked when a slot is free, otherwise disabled with the reason. */
    public static function fields(?Server $server): array
    {
        if (!self::offered($server)) {
            return [];
        }

        $refusal = self::refusalFor($server);

        return [
            Checkbox::make('backup_first')
                ->label('Make a backup first')
                ->default($refusal === null)
                ->disabled($refusal !== null)
                ->helperText($refusal ?? self::HINT),
        ];
    }

    /**
     * Makes sure a finished backup with this name exists before the change, or throws with what to do.
     * A backup of this name from the last 30 minutes that finished well is used again, so a second click goes ahead.
     * Otherwise one is started and waited for up to 20 seconds; a bigger server is backed up while the user waits.
     */
    public static function make(Server $server, string $name): void
    {
        $name = Str::limit($name, 180, '');
        $recent = $server->backups()->where('name', $name)->where('created_at', '>=', now()->subMinutes(30))->latest('id')->first();

        if ($recent && $recent->completed_at === null) {
            throw new RuntimeException(self::STILL_RUNNING);
        }
        if ($recent && $recent->is_successful) {
            return;
        }

        if ($refusal = self::refusalFor($server)) {
            throw new RuntimeException("The backup did not start, so nothing was changed. $refusal");
        }

        try {
            $backup = app(InitiateBackupService::class)->handle($server, $name);
        } catch (DisplayException|HttpException $exception) {
            // Pelican's own words: the backup limit, or too many backups in a short time.
            throw new RuntimeException('The backup did not start, so nothing was changed. ' . $exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);

            throw new RuntimeException('The backup did not start, so nothing was changed. The node did not answer. Try again in a minute.');
        }

        Activity::event('server:backup.start')
            ->subject($backup)
            ->property(['name' => $backup->name, 'locked' => false])
            ->log();

        // Wings reports back when the backup is done; the change must not touch files it is still reading.
        for ($waited = 0; $waited < 20 && $backup->refresh()->completed_at === null; $waited++) {
            Sleep::for(1)->second();
        }

        if ($backup->completed_at === null) {
            throw new RuntimeException(self::STILL_RUNNING);
        }
        if (!$backup->is_successful) {
            throw new RuntimeException('The backup failed, so nothing was changed. Check the Backups page, then try again.');
        }
    }

    private const STILL_RUNNING = 'The backup is still being made, so nothing has been changed yet. Do this again once it shows as finished on the Backups page. It will not make a second backup.';
}
