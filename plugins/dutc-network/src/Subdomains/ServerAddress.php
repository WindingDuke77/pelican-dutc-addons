<?php

namespace WindingDuke77\DutcNetwork\Subdomains;

use App\Enums\SubuserPermission;
use App\Models\Server;
use Boy132\Subdomains\Enums\RecordType;
use Boy132\Subdomains\Models\Subdomain;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The address a server shows (server card, sidebar, Server Details): its primary subdomain, as hosting panels often show a domain
 * instead of an IP and port. The port is left off when an SRV record carries it. Other add-ons call address() and
 * fall back to the allocation when it returns null (no Subdomains plugin, or no subdomain yet).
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

        $name = strtolower($subdomain->name . '.' . $subdomain->domain->nameWithPrefix());

        // The egg's records may include an SRV (its preset or custom records); an SRV subdomain is one. Otherwise players need the port.
        $hasSrv = $subdomain->record_type === RecordType::SRV
            || (in_array($subdomain->record_type, [RecordType::A, RecordType::AAAA, RecordType::CNAME], true) && app(PairedRecords::class)->hasSrv($server));

        return $hasSrv || !$server->allocation ? $name : $name . ':' . $server->allocation->port;
    }

    /** The chosen subdomain, or the oldest one; null without the Subdomains plugin or a subdomain. */
    public static function primary(Server $server): ?Subdomain
    {
        $subdomains = self::subdomains($server);
        $chosen = self::chosenId($server);

        return $subdomains->firstWhere('id', $chosen) ?? $subdomains->first();
    }

    /** @return Collection<int, Subdomain> oldest first */
    public static function subdomains(Server $server): Collection
    {
        if (!PairedRecords::subdomainsEnabled()) {
            return collect();
        }

        return once(fn () => Subdomain::query()->where('server_id', $server->id)->with('domain')->orderBy('id')->get());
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
                    ->options(($s = $server()) ? self::subdomains($s)->mapWithKeys(fn (Subdomain $d) => [$d->id => strtolower($d->getLabel())])->all() : []),
            ])
            ->action(function (array $data) use ($server) {
                $s = $server();
                // Only one of this server's own subdomains can be chosen.
                if (!$s || !self::subdomains($s)->contains('id', (int) $data['subdomain_id'])) {
                    return;
                }

                DB::table(self::TABLE)->updateOrInsert(['server_id' => $s->id], ['subdomain_id' => (int) $data['subdomain_id'], 'updated_at' => now(), 'created_at' => now()]);
                Notification::make()->title('Primary domain saved')->success()->send();
            });
    }

    private static function chosenId(Server $server): ?int
    {
        return Schema::hasTable(self::TABLE) ? DB::table(self::TABLE)->where('server_id', $server->id)->value('subdomain_id') : null;
    }
}
