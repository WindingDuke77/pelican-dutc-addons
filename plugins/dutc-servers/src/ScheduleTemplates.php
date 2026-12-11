<?php

namespace WindingDuke77\DutcServers;

use App\Enums\SubuserPermission;
use App\Enums\TablerIcon;
use App\Facades\Activity;
use App\Filament\Server\Resources\Schedules\ScheduleResource;
use App\Models\Schedule;
use App\Models\Server;
use App\Models\Task;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TimePicker;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\DB;

/**
 * "From a template" on Pelican's Schedules page: makes an ordinary schedule with its task, which can be edited
 * afterwards like any other.
 */
final class ScheduleTemplates
{
    /**
     * @return array<string, string> the templates this user may use on a server, by key
     */
    public static function available(int $backupLimit, bool $mayRestart, bool $mayBackup): array
    {
        return array_filter([
            'daily_restart' => $mayRestart ? 'Restart every day at a time you pick' : null,
            'nightly_backup' => $mayBackup && $backupLimit > 0 ? "Backup every night, keep the newest $backupLimit" : null,
            'restart_12h' => $mayRestart ? 'Restart every 12 hours' : null,
        ]);
    }

    /**
     * The schedule's cron fields for a template. $time is "HH:MM" (seconds are ignored), used by the daily ones.
     *
     * @return ?array{cron_minute: string, cron_hour: string, cron_day_of_month: string, cron_month: string, cron_day_of_week: string}
     */
    public static function cron(string $template, ?string $time = null): ?array
    {
        $at = preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(:\d\d)?$/', (string) $time, $match) ? [(string) (int) $match[2], (string) (int) $match[1]] : null;

        [$minute, $hour] = match ($template) {
            'daily_restart', 'nightly_backup' => $at ?? [null, null],
            'restart_12h' => ['0', '*/12'],
            default => [null, null],
        };

        return $minute === null ? null : ['cron_minute' => $minute, 'cron_hour' => $hour, 'cron_day_of_month' => '*', 'cron_month' => '*', 'cron_day_of_week' => '*'];
    }

    /** @return array<string, string> */
    private static function availableFor(Server $server): array
    {
        return self::available(
            (int) $server->backup_limit,
            (bool) user()?->can(SubuserPermission::ControlRestart, $server),
            (bool) user()?->can(SubuserPermission::BackupCreate, $server),
        );
    }

    public static function action(): Action
    {
        return Action::make('dutc_schedule_template')
            ->label('From a template')
            ->icon(TablerIcon::CalendarPlus)
            ->color('gray')
            ->authorize(function (): bool {
                $server = Filament::getTenant();

                return $server instanceof Server && (bool) user()?->can(SubuserPermission::ScheduleCreate, $server) && self::availableFor($server);
            })
            ->modalHeading('New schedule from a template')
            ->modalSubmitActionLabel('Make schedule')
            ->modalWidth('md')
            ->schema(fn () => [
                Select::make('template')->label('Template')->required()->live()
                    ->options(self::availableFor(Filament::getTenant()))
                    ->helperText('Makes a normal schedule. You can edit it afterwards like any other.'),
                TimePicker::make('time')->label('Time')->seconds(false)->default('04:00')->required()
                    ->visible(fn (Get $get): bool => in_array($get('template'), ['daily_restart', 'nightly_backup'], true))
                    ->helperText('In your timezone, ' . (user()?->timezone ?? 'UTC') . '.'),
            ])
            ->action(function (array $data): void {
                /** @var Server $server */
                $server = Filament::getTenant();
                $templates = self::availableFor($server);
                $cron = self::cron($data['template'] ?? '', $data['time'] ?? null);
                abort_unless(isset($templates[$data['template'] ?? '']) && $cron && user()?->can(SubuserPermission::ScheduleCreate, $server), 403);

                $timezone = user()->timezone ?? 'UTC';
                $backup = $data['template'] === 'nightly_backup';
                $name = $backup ? 'Nightly backup' : ($data['template'] === 'restart_12h' ? 'Restart every 12 hours' : 'Daily restart');

                $schedule = DB::transaction(function () use ($server, $cron, $timezone, $backup, $name): Schedule {
                    $schedule = Schedule::query()->create([
                        'server_id' => $server->id,
                        'name' => $name,
                        ...$cron,
                        'timezone' => $timezone,
                        'is_active' => true,
                        // A restart would start a server its owner stopped; a backup of a stopped server is still wanted.
                        'only_when_online' => !$backup,
                        'next_run_at' => ScheduleResource::getNextRun($cron['cron_minute'], $cron['cron_hour'], '*', '*', '*', $timezone),
                    ]);

                    // Pelican's scheduled backup deletes the oldest unlocked backup when the server is at its limit.
                    Task::query()->create([
                        'schedule_id' => $schedule->id,
                        'sequence_id' => 1,
                        'action' => $backup ? 'backup' : 'power',
                        'payload' => $backup ? '' : 'restart',
                        'time_offset' => 0,
                        'continue_on_failure' => false,
                    ]);

                    return $schedule;
                });

                // The same audit log entries as making the schedule and its task by hand.
                Activity::event('server:schedule.create')->property('name', $schedule->name)->log();
                $task = $schedule->tasks()->first();
                Activity::event('server:task.create')->subject($schedule, $task)
                    ->property(['name' => $schedule->name, 'action' => $task?->action, 'payload' => $task?->payload])->log();

                Notification::make()->title("Schedule made: $name")->body('Open it to change the time or add tasks.')->success()->send();
            });
    }
}
