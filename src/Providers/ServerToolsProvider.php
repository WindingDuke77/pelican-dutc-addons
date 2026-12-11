<?php

namespace WindingDuke77\DutcServers\Providers;

use App\Enums\ConsoleWidgetPosition;
use App\Enums\HeaderActionPosition;
use App\Filament\Server\Pages\Console;
use App\Filament\Server\Resources\Schedules\Pages\ListSchedules;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use WindingDuke77\DutcServers\Filament\Server\Widgets\ConsoleButtons;
use WindingDuke77\DutcServers\IdleWatch;
use WindingDuke77\DutcServers\ScheduleTemplates;

/** Console buttons, schedule templates and idle shutdown. Server notes live on Server Details itself. */
class ServerToolsProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Each can be turned off in Admin, Plugins, DUTC Servers, Settings.
        if (config('dutc-servers.console_buttons')) {
            Console::registerCustomWidgets(ConsoleWidgetPosition::AboveConsole, [ConsoleButtons::class]);
        }

        if (config('dutc-servers.schedule_templates')) {
            ListSchedules::registerCustomHeaderActions(HeaderActionPosition::Before, ScheduleTemplates::action());
        }

        if (config('dutc-servers.idle_shutdown')) {
            $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
                $schedule->call(fn () => app(IdleWatch::class)->run())
                    ->everyMinute()
                    ->name('dutc-servers-idle-watch')
                    // The lock lapses after 5 minutes, so a killed run cannot stop the watch for long.
                    ->withoutOverlapping(5);
            });
        }
    }
}
