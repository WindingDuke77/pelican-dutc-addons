<?php

namespace WindingDuke77\DutcServers;

use App\Filament\App\Resources\Servers\Pages\ListServers;
use App\Filament\Pages\Auth\EditProfile;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Facades\DB;

use function Livewire\on;

/** Each user picks which tab of the server list (My, Others', All) opens first. */
class ListTab
{
    public const TABS = ['my', 'other', 'all'];

    public static function register(): void
    {
        // Runs as the page first loads, never on later clicks. A ?tab= in the address still wins.
        on('mount', function ($component): void {
            if ($component instanceof EditProfile) {
                self::addToProfile($component, true);

                return;
            }

            if (!$component instanceof ListServers || request()->query('tab') !== null) {
                return;
            }

            $tab = self::chosen(user()?->id);
            if ($tab && array_key_exists($tab, $component->getCachedTabs())) {
                $component->activeTab = $tab;
            }
        });

        // The profile form is built again on every click, so the field is added again before the click is handled.
        on('hydrate', function ($component): void {
            if ($component instanceof EditProfile) {
                self::addToProfile($component, false);
            }
        });
    }

    public static function chosen(?int $userId): ?string
    {
        $tab = $userId ? DB::table('dutc_servers_list_tab')->where('user_id', $userId)->value('tab') : null;

        return in_array($tab, self::TABS, true) ? $tab : null;
    }

    public static function save(int $userId, ?string $tab): void
    {
        // My servers is Pelican's own first tab, so it needs no row.
        if (!in_array($tab, self::TABS, true) || $tab === 'my') {
            DB::table('dutc_servers_list_tab')->where('user_id', $userId)->delete();

            return;
        }

        DB::table('dutc_servers_list_tab')->updateOrInsert(['user_id' => $userId], ['tab' => $tab, 'updated_at' => now()]);
    }

    /** Adds the choice to the Dashboard box on Pelican's Customization tab, which has no hook for extra fields. */
    private static function addToProfile(EditProfile $page, bool $fill): void
    {
        $dashboard = collect($page->getSchema('form')?->getFlatComponents(withActions: false, withHidden: true) ?? [])
            ->first(fn ($component) => $component instanceof Section && $component->getHeading() === trans('profile.dashboard'));

        $fields = $dashboard?->getDefaultChildComponents();
        if (!is_array($fields) || collect($fields)->contains(fn ($field) => $field instanceof ToggleButtons && $field->getName() === 'dutc_list_tab')) {
            return;
        }

        $dashboard->schema([...$fields, self::field()]);

        if ($fill) {
            $page->data['dutc_list_tab'] = self::chosen(user()?->id) ?? 'my';
        }
    }

    private static function field(): ToggleButtons
    {
        return ToggleButtons::make('dutc_list_tab')
            ->label('Server list opens on')
            ->helperText('Saved as soon as you pick one. The tabs show only when you can see servers you do not own.')
            ->inline()
            ->options([
                'my' => trans('server/dashboard.tabs.my'),
                'other' => trans('server/dashboard.tabs.other'),
                'all' => trans('server/dashboard.tabs.all'),
            ])
            // Kept out of the profile's own save, which writes only the user's columns.
            ->dehydrated(false)
            ->live()
            ->afterStateUpdated(function (?string $state): void {
                self::save((int) user()?->id, $state);
                Notification::make()->title('Saved')->success()->send();
            });
    }
}
