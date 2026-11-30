<?php

namespace WindingDuke77\DutcNetwork\Subdomains;

use App\Models\Server;
use Boy132\Subdomains\Models\CloudflareDomain;
use Boy132\Subdomains\Models\Subdomain;
use Boy132\Subdomains\Services\SubdomainService;
use Filament\Notifications\Notification;
use Throwable;

/**
 * The Subdomains plugin saves every subdomain through SubdomainService (server page and admin page alike).
 * This takes its place in the container: the plugin's own record is made exactly as before, then the paired one.
 */
class PairedSubdomainService extends SubdomainService
{
    public function handle(array $data, ?Subdomain $subdomain = null): Subdomain
    {
        $pairs = app(PairedRecords::class);

        // An edit can rename it or change its type; drop the old pair first so the plugin's record never clashes with it.
        if ($subdomain) {
            $this->quietly(fn () => $pairs->remove($subdomain, $subdomain->getOriginal('name')));
        }

        // The egg decides the record type (Admin, Subdomain Records), so users only type a name.
        $server = $subdomain?->server ?? Server::query()->find($data['server_id'] ?? null);
        if ($server) {
            $domain = $subdomain?->domain ?? CloudflareDomain::query()->find($data['domain_id'] ?? null);
            $data['record_type'] = $pairs->mainType($server, $domain)->value;
        }

        $subdomain = parent::handle($data, $subdomain);

        $this->quietly(function () use ($pairs, $subdomain) {
            if ($reason = $pairs->sync($subdomain)) {
                Notification::make()->title('Only one DNS record was made')->body($reason)->warning()->send();
            }
        });

        return $subdomain;
    }

    /** The plugin's record is saved by now, so a failed extra record is a warning, not a failed save. */
    private function quietly(callable $work): void
    {
        try {
            $work();
        } catch (Throwable $exception) {
            report($exception);
            Notification::make()->title('The paired DNS record was not updated')->body($exception->getMessage())->warning()->send();
        }
    }
}
