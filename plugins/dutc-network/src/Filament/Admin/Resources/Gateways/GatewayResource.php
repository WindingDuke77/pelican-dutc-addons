<?php

namespace WindingDuke77\DutcNetwork\Filament\Admin\Resources\Gateways;

use App\Filament\Admin\Resources\Nodes\NodeResource;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use WindingDuke77\DutcNetwork\Filament\Admin\Resources\Gateways\Pages\ManageGateways;
use WindingDuke77\DutcNetwork\Models\Gateway;
use WindingDuke77\DutcNetwork\Services\Caddy;

class GatewayResource extends Resource
{
    protected static ?string $model = Gateway::class;

    protected static ?string $slug = 'gateways';

    protected static string|BackedEnum|null $navigationIcon = 'tabler-route';

    public static function getNavigationLabel(): string
    {
        return 'Central Gateways';
    }

    public static function getModelLabel(): string
    {
        return 'gateway';
    }

    public static function getNavigationGroup(): ?string
    {
        return NodeResource::getNavigationGroup();
    }

    /** @param  callable(string): bool  $valid */
    private static function rule(callable $valid, string $message): Closure
    {
        return fn () => function (string $attribute, mixed $value, Closure $fail) use ($valid, $message): void {
            if (!$valid(trim((string) $value))) {
                $fail($message);
            }
        };
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(191)->helperText('Server owners see this when they pick a gateway, for example "London".'),
            TextInput::make('address')
                ->label('Public address')
                ->required()
                ->maxLength(253)
                ->helperText('The hostname or IP address customers point their DNS at, for example gw1.example.com. Use a hostname if the IP may change: customers then make a CNAME and never need to update it.')
                ->dehydrateStateUsing(fn (string $state): string => strtolower(trim($state)))
                ->rule(self::rule(fn (string $value) => Gateway::validAddress(strtolower($value)), 'Use a hostname such as gw1.example.com or an IP address.')),
            TextInput::make('admin_url')
                ->label('Caddy admin API address')
                ->required()
                ->maxLength(191)
                ->placeholder('http://10.0.0.5:2019')
                ->dehydrateStateUsing(fn (string $state): string => trim($state))
                ->helperText('Where the panel reaches this Caddy\'s admin API. Keep it on a private network or behind a proxy that checks the header below. The panel manages the HTTP server "dutc" in that Caddy (port 443) and leaves the rest of its config alone; nothing else on that Caddy may listen on port 443.')
                ->rule(self::rule(fn (string $value) => Gateway::validAdminUrl($value), 'Use an http:// or https:// address without a user name, password or query.')),
            TextInput::make('auth_header')
                ->label('Header sent with every request (optional)')
                ->password()
                ->maxLength(1000)
                ->placeholder('Authorization: Bearer ...')
                ->helperText(fn (?Gateway $record) => 'For an admin API behind a proxy that checks a header. Stored encrypted.' . ($record?->auth_header ? ' A header is saved: leave this empty to keep it.' : ''))
                ->formatStateUsing(fn () => null)
                ->dehydrated(fn (?string $state): bool => filled($state))
                ->dehydrateStateUsing(fn (string $state): string => trim($state))
                ->rule(self::rule(fn (string $value) => $value === '' || Gateway::validHeader($value), 'Use one line in the form "Name: value".')),
        ]);
    }

    /** Pushes and says how it went; also the connection test after a gateway is added or changed. */
    public static function pushAndNotify(Gateway $gateway): void
    {
        $error = app(Caddy::class)->push($gateway);

        $error
            ? Notification::make()->title("Could not update {$gateway->name}")->body($error)->danger()->persistent()->send()
            : Notification::make()->title("{$gateway->name} is up to date")->success()->send();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('address')->label('Public address')->fontFamily('mono')->searchable(),
                TextColumn::make('admin_url')->label('Admin API')->fontFamily('mono'),
                TextColumn::make('domains_count')->counts('domains')->label('Domains'),
                TextColumn::make('push_status')
                    ->label('Last push')
                    ->badge()
                    ->state(fn (Gateway $gateway): string => match (true) {
                        $gateway->pushed_at === null => 'Not yet',
                        filled($gateway->push_error) => 'Failed',
                        default => 'Done',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'Done' => 'success',
                        'Failed' => 'danger',
                        default => 'gray',
                    })
                    ->description(fn (Gateway $gateway): ?string => $gateway->push_error ?: $gateway->pushed_at?->diffForHumans())
                    ->wrap(),
            ])
            ->recordActions([
                Action::make('push')
                    ->label('Push now')
                    ->tooltip('Send this gateway its domains again')
                    ->icon('tabler-refresh')
                    ->authorize(fn (Gateway $record): bool => (bool) user()?->can('update', $record))
                    ->action(fn (Gateway $record) => self::pushAndNotify($record)),
                Action::make('remove_header')
                    ->label('Remove header')
                    ->tooltip('Stop sending the saved header')
                    ->icon('tabler-key-off')
                    ->color('gray')
                    ->visible(fn (Gateway $record): bool => filled($record->auth_header))
                    ->authorize(fn (Gateway $record): bool => (bool) user()?->can('update', $record))
                    ->requiresConfirmation()
                    ->action(fn (Gateway $record) => $record->update(['auth_header' => null])),
                EditAction::make()->after(fn (Gateway $record) => self::pushAndNotify($record)),
                DeleteAction::make()->modalDescription('Its custom domains are deleted too, and the panel takes its routes off that Caddy if it can reach it.'),
            ])
            ->emptyStateHeading('No gateways')
            ->emptyStateDescription('Add a Caddy server to let server owners use their own domains. Customers point DNS at the gateway once, and it keeps working when a server moves to another node.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageGateways::route('/')];
    }
}
