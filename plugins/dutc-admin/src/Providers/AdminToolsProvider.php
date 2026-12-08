<?php

namespace WindingDuke77\DutcAdmin\Providers;

use App\Enums\HeaderActionPosition;
use App\Filament\Admin\Resources\Activities\Pages\ListActivities;
use App\Filament\Admin\Resources\Servers\Pages\EditServer;
use App\Models\ActivityLog;
use App\Models\Role;
use Filament\Support\Facades\FilamentView;
use Illuminate\Support\Collection;
use WindingDuke77\DutcAdmin\Filament\Admin\AuditExport;
use WindingDuke77\DutcAdmin\Filament\Admin\ServerHeaderActions;
use WindingDuke77\DutcAdmin\Models\RedactionRule;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\ServiceProvider;

class AdminToolsProvider extends ServiceProvider
{
    public function register(): void
    {
        // viewList, view, create, update and delete for each, given to roles in Admin, Roles (Root Admin has all).
        foreach (['dutc_package', 'dutc_switch_group', 'dutc_redaction_rule'] as $model) {
            Role::registerCustomDefaultPermissions($model);
        }
    }

    public function boot(): void
    {
        // Redaction rules run on every new audit log entry, whoever or whatever logs it (unless turned off in
        // Admin, Plugins, DUTC Admin, Settings, which also hides their page).
        if (config('dutc-admin.redaction')) {
            ActivityLog::creating(function (ActivityLog $log): void {
                $properties = $log->properties;
                $array = $properties instanceof Collection ? $properties->toArray() : (array) $properties;
                $redacted = RedactionRule::redact(RedactionRule::hideSecretVariable($log->event, $array));

                if ($redacted !== $array) {
                    $log->properties = $properties instanceof Collection ? collect($redacted) : $redacted;
                }
            });
        }

        // "Export to CSV" on Admin, Activity, for what the table shows.
        if (config('dutc-admin.audit_export')) {
            ListActivities::registerCustomHeaderActions(HeaderActionPosition::Before, AuditExport::make());
        }

        // "Clone" and "Create Package" on the admin server page.
        if (config('dutc-admin.server_actions')) {
            EditServer::registerCustomHeaderActions(HeaderActionPosition::Before, ...ServerHeaderActions::make());
        }

        // Layout for the egg catalogue; colours come from the panel theme.
        FilamentView::registerRenderHook(PanelsRenderHook::STYLES_AFTER, fn (): string => <<<'HTML'
            <style>
                .dutc-catalog { display: grid; gap: 16px; }
                .dutc-catalog-filters { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
                .dutc-catalog-search { flex: 1; min-width: 220px; }
                .dutc-catalog-grid { display: grid; gap: 12px; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); }
                .dutc-catalog-head { display: flex; justify-content: space-between; gap: 12px; align-items: flex-start; }
                .dutc-catalog-name { font-size: 14px; font-weight: 600; }
                .dutc-catalog-source { font-size: 12px; opacity: .65; }
                .dutc-catalog-text { margin-top: 8px; font-size: 13px; opacity: .8; }
            </style>
            HTML);
    }
}
