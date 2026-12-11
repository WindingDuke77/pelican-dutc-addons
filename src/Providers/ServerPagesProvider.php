<?php

namespace WindingDuke77\DutcServers\Providers;

use App\Enums\HeaderActionPosition;
use App\Enums\HeaderWidgetPosition;
use App\Filament\Server\Pages\Startup;
use App\Models\ActivityLog;
use App\Models\Server;
use App\Models\Subuser;
use App\Models\User;
use Filament\Tables\Columns\IconColumn;
use App\Filament\Server\Resources\Activities\Pages\ListActivities;
use App\Filament\Server\Resources\Backups\Pages\ListBackups;
use App\Filament\Server\Resources\Subusers\Pages\ListSubusers;
use App\Filament\Server\Resources\Subusers\SubuserResource;
use Filament\Support\Facades\FilamentView;
use Filament\Tables\Grouping\Group;
use Filament\View\PanelsRenderHook;
use Filament\Tables\Table;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\ServiceProvider;
use WindingDuke77\DutcServers\Filament\Server\Widgets\BackupStorage;
use WindingDuke77\DutcServers\Filament\Server\Widgets\SubuserOverview;
use WindingDuke77\DutcServers\Filament\Server\Widgets\UsageChart;
use WindingDuke77\DutcServers\VersionSwitch;
use Livewire\Livewire;

class ServerPagesProvider extends ServiceProvider
{
    public function boot(): void
    {
        Livewire::component('dutc-backup-storage', BackupStorage::class);
        Livewire::component('dutc-subuser-overview', SubuserOverview::class);
        Livewire::component('dutc-usage-chart', UsageChart::class);

        // The version switch is on Server Options (Pelican's Startup page) as well as on Server Details.
        // Pelican's form pages share one header action list, so it is limited to Startup.
        if (config('dutc-servers.version_switch')) {
            Startup::registerCustomHeaderActions(HeaderActionPosition::Before, VersionSwitch::action(Startup::class));
        }

        // Each of the rest can be turned off in Admin, Plugins, DUTC Servers, Settings ("Backup and subuser extras").
        if (!config('dutc-servers.list_extras')) {
            $this->registerStyles();

            return;
        }

        // Stat boxes above the lists, as in the old panel.
        ListBackups::registerCustomHeaderWidgets(HeaderWidgetPosition::Before, BackupStorage::class);
        ListSubusers::registerCustomHeaderWidgets(HeaderWidgetPosition::Before, SubuserOverview::class);

        $this->registerStyles();
        $this->registerListColumns();
    }

    private function registerStyles(): void
    {

        // Layout for this add-on's pages and boxes; colours come from the panel theme.
        FilamentView::registerRenderHook(PanelsRenderHook::STYLES_AFTER, fn (): string => <<<'HTML'
            <style>
                /* minmax(0, ...) and min(..., 100%) keep these grids inside a phone screen instead of growing to fit their text. */
                .dutc-details { display: grid; gap: 16px; grid-template-columns: minmax(0, 1fr); min-width: 0; }
                .dutc-details-columns { display: grid; gap: 16px; grid-template-columns: repeat(auto-fit, minmax(min(280px, 100%), 1fr)); align-items: start; }
                .dutc-details-name { display: flex; align-items: center; justify-content: space-between; gap: 16px; font-size: 14px; font-weight: 500; }
                .dutc-details-switch { display: flex; align-items: center; gap: 12px; font-size: 14px; cursor: pointer; }
                .dutc-details-idle { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
                .dutc-details-minutes { width: 11rem; }
                .dutc-details-error { margin-top: 6px; font-size: 13px; color: var(--danger-500, #ef4444); }
                .dutc-details-notes-form { display: grid; gap: 8px; }
                .dutc-details-notes-box { display: block; width: 100%; min-height: 6rem; padding: 8px 12px; border: 0; background: transparent; color: inherit; font-size: 14px; resize: vertical; outline: none; }
                .dutc-details-notes-bar { display: flex; justify-content: flex-end; }
                .dutc-details-notes { margin: 0; font-size: 14px; white-space: pre-wrap; overflow-wrap: anywhere; }
                .dutc-details-notes-meta { margin-top: 8px; font-size: 12px; opacity: .7; }
                .dutc-console-buttons { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
                .dutc-details-link { font-size: 13px; font-weight: 400; color: var(--primary-400, #60a5fa); }
                .dutc-details-list { display: grid; gap: 10px; margin: 0; }
                .dutc-details-list > div { display: flex; justify-content: space-between; gap: 16px; font-size: 13px; }
                .dutc-details-list dt { text-transform: uppercase; letter-spacing: .04em; font-size: 12px; opacity: .7; }
                .dutc-details-list dd { margin: 0; font-weight: 500; text-align: right; overflow-wrap: anywhere; }
                .dutc-overview { display: grid; gap: 16px; grid-template-columns: minmax(0, 1fr); min-width: 0; }
                .dutc-overview-stats { display: grid; gap: 16px; grid-template-columns: repeat(auto-fit, minmax(min(200px, 100%), 1fr)); }
                .dutc-overview-label { font-size: 12px; text-transform: uppercase; letter-spacing: .04em; opacity: .7; }
                .dutc-overview-value { font-size: 22px; font-weight: 600; }
                .dutc-overview-value span { font-size: 13px; font-weight: 400; opacity: .7; }
                .dutc-overview-change { display: flex; justify-content: space-between; gap: 16px; padding: 6px 0; font-size: 13px; }
                .dutc-overview-change time, .dutc-overview-empty { opacity: .7; font-size: 12px; }
            </style>
            HTML);
    }

    private function registerListColumns(): void
    {
        // The subuser list also shows each subuser's 2FA and when they last did anything on this server.
        // (Pelican's own table hook; a Table::configureUsing column would be replaced by the page's own columns.)
        SubuserResource::modifyTable(function (Table $table): Table {
            return $table->pushColumns([
                IconColumn::make('dutc_2fa')
                    ->label('2FA')
                    ->boolean()
                    ->state(fn (Subuser $subuser): bool => filled($subuser->user?->mfa_app_secret) || (bool) $subuser->user?->mfa_email_enabled),
                TextColumn::make('dutc_last_active')
                    ->label('Last active')
                    ->placeholder('Never')
                    ->since()
                    ->state(fn (Subuser $subuser) => ActivityLog::query()
                        ->where('actor_type', (new User())->getMorphClass())
                        ->where('actor_id', $subuser->user_id)
                        ->whereHas('subjects', fn ($query) => $query->where('subject_type', (new Server())->getMorphClass())->where('subject_id', $subuser->server_id))
                        ->max('timestamp')),
            ]);
        });

        // The audit log grouped by day ("Sunday 29 November 2026"), newest first.
        Table::configureUsing(function (Table $table): void {
            if ($table->getLivewire() instanceof ListActivities) {
                $table->defaultGroup(
                    Group::make('timestamp')
                        ->label('Day')
                        ->date()
                        ->titlePrefixedWithLabel(false)
                        ->collapsible()
                        ->orderQueryUsing(fn ($query, string $direction) => $query->orderBy('timestamp', 'desc')),
                );
            }
        });
    }
}
