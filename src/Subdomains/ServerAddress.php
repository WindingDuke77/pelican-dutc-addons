<?php

namespace WindingDuke77\DutcNetwork\Subdomains;

use App\Enums\SubuserPermission;
use App\Models\Server;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use WindingDuke77\DutcNetwork\Models\GameSubdomain;

/**
 * The address a server shows (server card, sidebar, Server Details): its primary subdomain, as hosting panels often show a domain
 * instead of an IP and port. The port is left off when an SRV record carries it. Other add-ons call address() and
 * fall back to the allocation when it returns null (subdomains turned off, or none yet).
 */
final class ServerAddress
{
    private const TABLE = 'dutc_primary_subdomains';

    public static function address(Server $server): ?string
    {
        $subdomain = self::primary($server);
        if (!$subdomain) {
            return null;
        }

        return app(Records::class)->hasSrv($server) || !$server->allocation ? $subdomain->address() : $subdomain->address() . ':' . $server->allocation->port;
    }

    /** The chosen subdomain, or the oldest one; null without one. */
    public static function primary(Server $server): ?GameSubdomain
    {
        $subdomains = self::subdomains($server);
        $chosen = once(fn () => DB::table(self::TABLE)->where('server_id', $server->id)->value('subdomain_id'));

        return $subdomains->firstWhere('id', $chosen) ?? $subdomains->first();
    }

    /** @return Collection<int, GameSubdomain> oldest first */
    public static function subdomains(Server $server): Collection
    {
        if (!config('dutc-network.subdomains')) {
            return collect();
        }

        return once(fn () => GameSubdomain::query()->where('server_id', $server->id)->with('domain')->orderBy('id')->get());
    }

    public static function choose(Server $server, int $subdomainId): void
    {
        DB::table(self::TABLE)->updateOrInsert(['server_id' => $server->id], ['subdomain_id' => $subdomainId, 'updated_at' => now(), 'created_at' => now()]);
    }

    /** "Primary domain" on Server Details: which subdomain the panel shows as this server's address. */
    public static function chooseAction(): Action
    {
        $server = fn (): ?Server => ($tenant = Filament::getTenant()) instanceof Server ? $tenant : null;

        return Action::make('dutcPrimaryDomain')
            ->label('Primary domain')
            ->icon('tabler-world')
            ->button()
            ->color('gray')
            ->visible(fn () => ($s = $server()) && self::subdomains($s)->count() > 1)
            ->authorize(fn () => ($s = $server()) && (bool) user()?->can(SubuserPermission::SettingsRename, $s))
            ->modalHeading('Primary domain')
            ->modalDescription('The domain shown as this server\'s address on the server list, in the sidebar and here.')
            ->modalWidth('md')
            ->fillForm(fn () => ['subdomain_id' => ($s = $server()) ? self::primary($s)?->id : null])
            ->schema(fn () => [
                Select::make('subdomain_id')->label('Domain')->required()->native(false)
                    ->options(($s = $server()) ? self::subdomains($s)->mapWithKeys(fn (GameSubdomain $d) => [$d->id => $d->address()])->all() : []),
            ])
            ->action(function (array $data) use ($server) {
                $s = $server();
                // Only one of this server's own subdomains can be chosen.
                if (!$s || !self::subdomains($s)->contains('id', (int) $data['subdomain_id'])) {
                    return;
                }

                self::choose($s, (int) $data['subdomain_id']);
                Notification::make()->title('Primary domain saved')->success()->send();
            });
    }
}
