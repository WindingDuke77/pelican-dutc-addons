<?php

namespace WindingDuke77\DutcPanel\Filament\Admin\Pages;

use App\Models\User;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use WindingDuke77\DutcPanel\Auth\TwoFactorRule;
use WindingDuke77\DutcPanel\Models\TwoFactorGrace;

/** Users the 2FA rule covers who have not turned on two-factor sign-in, with the days each has left. */
class TwoFactorReport extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = '2fa-report';

    protected static string|BackedEnum|null $navigationIcon = 'tabler-shield-lock';

    protected string $view = 'dutc-panel::table-page';

    public static function getNavigationLabel(): string
    {
        return '2FA Report';
    }

    public function getTitle(): string
    {
        return '2FA Report';
    }

    public static function getNavigationGroup(): ?string
    {
        return trans('admin/dashboard.user');
    }

    public function getSubheading(): ?string
    {
        $who = TwoFactorRule::rule() === 'admins' ? 'Admins' : 'Everyone';

        return "$who must turn on two-factor sign-in within " . TwoFactorRule::graceDays() . ' days. These users have not yet. Users that Pelican\'s own 2FA setting covers are left out.';
    }

    public static function canAccess(): bool
    {
        return (bool) user()?->can('viewList user');
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => self::rows())
            ->paginated(false)
            ->columns([
                TextColumn::make('username'),
                TextColumn::make('email'),
                IconColumn::make('admin')->boolean(),
                TextColumn::make('days')->label('Days left')->badge()
                    ->placeholder('Not started')
                    ->formatStateUsing(fn (int $state): string => $state > 0 ? (string) $state : 'Locked out')
                    ->color(fn (?int $state): string => match (true) {
                        $state === null => 'gray',
                        $state <= 0 => 'danger',
                        $state <= 7 => 'warning',
                        default => 'gray',
                    }),
            ])
            ->emptyStateHeading('Nobody is missing two-factor sign-in')
            ->emptyStateDescription('Everyone the rule covers has turned it on.');
    }

    /** @return array<int, array<string, mixed>> */
    private static function rows(): array
    {
        // shortcut: loads every covered user into memory, fine for thousands; page it in SQL if panels get far bigger.
        $starts = TwoFactorGrace::query()->pluck('starts_at', 'user_id');

        return User::query()
            ->when(TwoFactorRule::rule() === 'admins', fn ($query) => $query->has('roles'))
            ->with('roles')
            ->orderBy('username')
            ->get()
            ->filter(fn (User $user): bool => TwoFactorRule::appliesTo($user) && !TwoFactorRule::hasTwoFactor($user))
            ->map(fn (User $user): array => [
                'username' => $user->username,
                'email' => $user->email,
                'admin' => $user->isAdmin(),
                // No start date yet: the period starts on their next page load or the daily run.
                'days' => isset($starts[$user->id])
                    ? TwoFactorRule::daysLeft($starts[$user->id]->getTimestamp(), TwoFactorRule::graceDays(), time())
                    : null,
            ])
            ->values()
            ->all();
    }
}
