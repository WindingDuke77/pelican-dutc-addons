<?php

namespace WindingDuke77\DutcServers\Providers;

use App\Enums\ContainerStatus;
use App\Enums\HeaderActionPosition;
use App\Enums\SubuserPermission;
use App\Enums\TablerIcon;
use App\Filament\App\Resources\Servers\Pages\ListServers;
use App\Filament\Server\Pages\Console;
use App\Models\Server;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Support\Enums\Size;
use Filament\Support\Facades\FilamentView;
use Filament\Tables\Table;
use Filament\View\PanelsRenderHook;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use WindingDuke77\DutcServers\Livewire\FavouriteStar;
use WindingDuke77\DutcServers\Models\FavouriteServer;

/** Favourite servers (a star, favourites first in the list) and a Kill button that is always there. */
class FavouritesProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Both can be turned off in Admin, Plugins, DUTC Servers, Settings.
        if (config('dutc-servers.kill_button')) {
            $this->registerKill();
        }

        if (!config('dutc-servers.favourite_servers')) {
            return;
        }

        // Lets the DUTC Theme know it can show the stars on its cards.
        config(['dutc-servers.favourites' => true]);

        Livewire::component('dutc-favourite-star', FavouriteStar::class);

        Table::configureUsing(function (Table $table): void {
            if (!$table->getLivewire() instanceof ListServers) {
                return;
            }

            $table->defaultSort(fn (Builder $query): Builder => self::favouritesFirst($query));
        });

        $this->registerStarLook();
    }

    private function registerKill(): void
    {
        // Pelican shows its own Kill only while a server is stopping, so this covers the rest.
        Console::registerCustomHeaderActions(
            HeaderActionPosition::After,
            Action::make('dutc_kill')
                ->label(trans('server/console.power_actions.kill'))
                ->tooltip(trans('server/console.power_actions.kill_tooltip'))
                ->color('danger')
                ->icon(TablerIcon::AlertSquare)
                ->size(Size::ExtraLarge)
                ->requiresConfirmation()
                ->authorize(function (): bool {
                    $server = Filament::getTenant();

                    return $server instanceof Server && (bool) user()?->can(SubuserPermission::ControlStop, $server);
                })
                ->visible(fn (Console $livewire): bool => !(method_exists($livewire->status, 'isKillable') && $livewire->status->isKillable()))
                ->disabled(fn (Console $livewire): bool => $livewire->status !== ContainerStatus::Running || (bool) Filament::getTenant()?->isInConflictState())
                ->action(fn (Console $livewire) => $livewire->dispatch('setServerState', uuid: Filament::getTenant()?->uuid, state: 'kill')),
        );
    }

    private function registerStarLook(): void
    {
        // The star on any theme; the DUTC Theme restyles it on top. :where() keeps it at zero specificity.
        FilamentView::registerRenderHook(PanelsRenderHook::STYLES_AFTER, fn (): string => <<<'HTML'
            <style>
                :where(.dutc-star) { display: inline-grid; flex: none; place-items: center; width: 18px; height: 24px; border-radius: 6px; color: var(--gray-400); cursor: pointer; }
                :where(.dutc-star:hover) { color: var(--gray-600); }
                :where(.dark .dutc-star:hover) { color: var(--gray-200); }
                :where(.dutc-star.dutc-star-on) { color: rgb(255 197 61); }
                :where(.dutc-star-icon) { width: 16px; height: 16px; flex: none; }
                :where(.dutc-star):focus-visible { outline: 2px solid var(--primary-500); outline-offset: 2px; border-radius: 4px; }
            </style>
            HTML);

        // Starring a server on the server list reloads the list so it moves to the top.
        FilamentView::registerRenderHook(PanelsRenderHook::BODY_END, fn (): string => <<<'HTML'
            <script>
                (() => {
                    if (window.dutcFavouritesWired) return;
                    window.dutcFavouritesWired = true;
                    const wire = () => Livewire.on('dutc-favourites-changed', () => {
                        if (document.querySelector('.fi-resource-list-records-page .slate-server')) {
                            Livewire.navigate(window.location.href);
                        }
                    });
                    window.Livewire ? wire() : document.addEventListener('livewire:init', wire);
                })();
            </script>
            HTML);
    }

    /** The server list with this user's favourites first, then by id. */
    public static function favouritesFirst(Builder $query): Builder
    {
        // Pelican lists servers with distinct('servers.id'), which PostgreSQL runs as DISTINCT ON, and that must lead
        // the ORDER BY. There the de-duplicated list becomes a subquery, so it can be sorted any way.
        if ($query->getQuery()->distinct && $query->getConnection()->getDriverName() === 'pgsql') {
            $query->setQuery($query->getModel()->newQueryWithoutScopes()->getQuery()->fromSub($query->getQuery()->clone(), 'servers'));
        }

        // The query builder (not raw SQL) so a DB_PREFIX is applied.
        return $query
            ->orderByDesc(FavouriteServer::query()->selectRaw('count(*)')->whereColumn('server_id', 'servers.id')->where('user_id', user()?->id ?? 0))
            ->orderBy('servers.id');
    }
}
