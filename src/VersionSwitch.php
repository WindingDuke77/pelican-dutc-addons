<?php

namespace WindingDuke77\DutcServers;

use App\Enums\ContainerStatus;
use App\Enums\SubuserPermission;
use App\Enums\TablerIcon;
use App\Facades\Activity;
use App\Models\Egg;
use App\Models\Server;
use App\Models\ServerVariable;
use App\Repositories\Daemon\DaemonServerRepository;
use App\Services\Eggs\EggChangerService;
use App\Services\Servers\ReinstallServerService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use Throwable;

/**
 * "Switch edition or version": reinstall with another egg (edition) and/or version. Shown on
 * Server Details and on Server Options (Pelican's Startup page); the server is read when clicked.
 */
final class VersionSwitch
{
    /** @param class-string|null $onlyOn show it only on this page (for header action lists Pelican shares between pages) */
    public static function action(?string $onlyOn = null): Action
    {
        $switch = new self();
        $server = fn (): ?Server => ($tenant = Filament::getTenant()) instanceof Server ? $tenant : null;

        return Action::make('changeVersion')
            ->label('Change version')
            ->icon(TablerIcon::ArrowsExchange)
            ->button()
            ->color('gray')
            ->visible(fn ($livewire) => (!$onlyOn || $livewire instanceof $onlyOn)
                && ($s = $server()) && ($switch->allowedEggs($s)->count() > 1 || $switch->versionVariable($s->egg) !== null))
            ->authorize(fn () => ($s = $server()) && user()?->can(SubuserPermission::StartupUpdate, $s) && user()?->can(SubuserPermission::SettingsReinstall, $s))
            ->modalHeading('Switch edition or version')
            ->modalDescription('The server is reinstalled with the edition and version you pick. Worlds and config files stay, but mods and plugins may not work on another edition or version, so make a backup first. The server must be stopped.')
            // fillForm skips the fields' own defaults, so the backup box's starting value is set here too.
            ->fillForm(fn () => ['egg_id' => $server()?->egg_id, 'version' => $server() ? $switch->versionValue($server()) : null,
                'backup_first' => BackupFirst::offered($server()) && BackupFirst::refusalFor($server()) === null])
            ->schema(fn () => [
                Select::make('egg_id')->label('Edition')->options($server() ? $switch->allowedEggs($server())->all() : [])->required()->native(false),
                TextInput::make('version')->label('Version')->helperText('For example 1.21.4, or latest. Leave empty to keep the egg\'s default.')->regex('/^[A-Za-z0-9._-]{1,32}$/'),
                ...BackupFirst::fields($server()),
            ])
            ->modalSubmitActionLabel('Reinstall with this version')
            ->action(fn (array $data) => $switch->change($server(), (int) $data['egg_id'], (string) ($data['version'] ?? ''), !empty($data['backup_first'])));
    }

    /** Admin-level control here: Root Admin, or an admin role allowed to edit servers on this server's node. */
    public function isAdmin(Server $server): bool
    {
        return (bool) user()?->can('update server', $server) && user()->canTarget($server->node);
    }

    /**
     * Eggs this user may move the server to. Admins: the Minecraft editions (only from one of them) plus any switch
     * group with this egg. Others: the switch groups with this egg, only when Egg Switching is on (DUTC Admin add-on).
     *
     * @return Collection<int, string> egg id => name, current egg included
     */
    public function allowedEggs(Server $server): Collection
    {
        $ids = [];
        $admin = $this->isAdmin($server);

        $editions = Egg::query()->whereIn('name', config('dutc-servers.editions', []))->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($admin && in_array((int) $server->egg_id, $editions, true)) {
            $ids = $editions;
        }

        // Egg switching groups come from DUTC Admin, when installed and wanted here (DUTC Servers settings).
        if (config('dutc-servers.switch_groups') && ($admin || config('dutc-admin.egg_switching')) && Schema::hasTable('dutc_switch_groups')) {
            foreach (DB::table('dutc_switch_groups')->pluck('egg_ids') as $json) {
                $group = array_map('intval', (array) json_decode((string) $json, true));
                if (in_array((int) $server->egg_id, $group, true)) {
                    $ids = array_merge($ids, $group);
                }
            }
        }

        $ids[] = (int) $server->egg_id;

        return Egg::query()->whereIn('id', array_unique($ids))->orderBy('name')->pluck('name', 'id');
    }

    /** The egg variable that holds the game version, if this egg has one. */
    public function versionVariable(Egg $egg): ?object
    {
        foreach (config('dutc-servers.version_variables', []) as $name) {
            if ($found = $egg->variables->firstWhere('env_variable', $name)) {
                return $found;
            }
        }

        return null;
    }

    public function versionValue(Server $server): ?string
    {
        $variable = $this->versionVariable($server->egg);

        return $variable
            ? (ServerVariable::query()->where('server_id', $server->id)->where('variable_id', $variable->id)->value('variable_value') ?? $variable->default_value)
            : null;
    }

    public function change(?Server $server, int $eggId, string $version, bool $backupFirst = false): void
    {
        if (!$server) {
            return;
        }

        // Never trust the submitted egg: it must be one this user may switch to.
        if (!$this->allowedEggs($server)->has($eggId)) {
            Notification::make()->title('You cannot switch to that egg')->danger()->send();

            return;
        }

        // Asked fresh: the cached status can be a minute old.
        $state = app(DaemonServerRepository::class)->setServer($server)->getState();
        if ($state !== ContainerStatus::Offline) {
            Notification::make()->title($state === null ? 'The node did not answer' : 'Stop the server first')
                ->body($state === null ? 'Try again in a minute.' : 'The version can only be changed while the server is offline.')->warning()->send();

            return;
        }

        // Check everything before touching the server, so a refusal leaves it exactly as it was.
        $problem = $this->preflight($server, Egg::query()->with('variables')->findOrFail($eggId), $version);
        if ($problem !== null) {
            Notification::make()->title('Nothing was changed')->body($problem)->warning()->persistent()->send();

            return;
        }

        if ($backupFirst && config('dutc-servers.backup_first')) {
            try {
                BackupFirst::make($server, 'Before version change');
            } catch (RuntimeException $exception) {
                Notification::make()->title('Backup first')->body($exception->getMessage())->warning()->persistent()->send();

                return;
            }
        }

        try {
            DB::transaction(function () use ($server, $eggId, $version): void {
                if ($eggId !== $server->egg_id) {
                    app(EggChangerService::class)->handle($server, $eggId, keepOldVariables: true);
                    $server->refresh();
                }

                $variable = $this->versionVariable($server->egg);
                if ($variable && $version !== '') {
                    ServerVariable::query()->updateOrCreate(
                        ['server_id' => $server->id, 'variable_id' => $variable->id],
                        ['variable_value' => $version],
                    );
                }

                // Paper's download service refuses requests without a user agent naming who is asking.
                $this->fillEmpty($server, 'USER_AGENT', config('app.name') . '/' . config('app.version') . ' (' . config('app.url') . ')');
            });
        } catch (Throwable $exception) {
            $server->refresh();
            report($exception);
            Notification::make()->title('The version was not changed')->body($exception->getMessage())->danger()->send();

            return;
        }

        // Saved first: Wings starts the reinstall in the background and reads the egg back from the panel.
        try {
            app(ReinstallServerService::class)->handle($server);
        } catch (Throwable $exception) {
            report($exception);
            Notification::make()->title('The version was changed, but the reinstall did not start')
                ->body('The server is set to ' . $server->egg->name . ' ' . $version . '. Reinstall it from Settings to download it. ' . $exception->getMessage())
                ->danger()->persistent()->send();

            return;
        }

        Activity::event('server:startup.edit')
            ->property(['edition' => $server->egg->name, 'version' => $version, 'reinstall' => true])
            ->log();

        Notification::make()->title('Reinstalling with ' . $server->egg->name . ' ' . $version)->success()->send();
    }

    private function fillEmpty(Server $server, string $env, string $value): void
    {
        $variable = $server->egg->variables->firstWhere('env_variable', $env);
        if (!$variable) {
            return;
        }

        $row = ServerVariable::query()->firstOrNew(['server_id' => $server->id, 'variable_id' => $variable->id]);
        if (blank($row->variable_value)) {
            $row->variable_value = $value;
            $row->save();
        }
    }

    /**
     * Why the change cannot go ahead, or null. Uses the values the server will have after the switch:
     * current values carried over by name (as EggChangerService does), the new version and the user agent default.
     */
    private function preflight(Server $server, Egg $egg, string $version): ?string
    {
        $rulesOf = fn ($variable): array => is_string($variable->rules) ? explode('|', $variable->rules) : (array) $variable->rules;
        $current = ServerVariable::query()->where('server_id', $server->id)->with('variable')->get()
            ->mapWithKeys(fn ($row) => [$row->variable?->env_variable => $row->variable_value]);

        $versionVariable = $this->versionVariable($egg);

        if ($version !== '' && $versionVariable) {
            if (!$this->isAdmin($server) && !$versionVariable->user_editable) {
                return 'The admin has locked the version for this game.';
            }

            if (Validator::make(['value' => $version], ['value' => $rulesOf($versionVariable)])->fails()) {
                return "This game does not accept \"$version\" as a version.";
            }
        }

        $missing = $egg->variables
            ->filter(fn ($variable) => in_array('required', $rulesOf($variable), true))
            ->filter(function ($variable) use ($current, $version, $versionVariable) {
                $value = ($versionVariable && $variable->id === $versionVariable->id && $version !== '')
                    ? $version
                    : ($current[$variable->env_variable] ?? $variable->default_value);

                return blank($value) && $variable->env_variable !== 'USER_AGENT';
            })
            ->map(fn ($variable) => $variable->name)
            ->values()
            ->all();

        return $missing ? 'Fill in these startup settings first: ' . implode(', ', $missing) . '.' : null;
    }
}
