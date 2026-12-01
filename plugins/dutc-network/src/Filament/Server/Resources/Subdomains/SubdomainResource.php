<?php

namespace WindingDuke77\DutcNetwork\Filament\Server\Resources\Subdomains;

use App\Models\Server;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Throwable;
use WindingDuke77\DutcNetwork\Filament\Server\Resources\Subdomains\Pages\ListSubdomains;
use WindingDuke77\DutcNetwork\Models\DnsDomain;
use WindingDuke77\DutcNetwork\Models\GameSubdomain;
use WindingDuke77\DutcNetwork\Subdomains\GameSubdomains;
use WindingDuke77\DutcNetwork\Subdomains\Records;
use WindingDuke77\DutcNetwork\Subdomains\ServerAddress;

class SubdomainResource extends Resource
{
    protected static ?string $model = GameSubdomain::class;

    protected static ?string $tenantRelationshipName = 'dutcSubdomains';

    // Not "subdomains": the official Subdomains plugin uses that, and both may be enabled while moving over.
    protected static ?string $slug = 'game-subdomains';

    protected static ?int $navigationSort = 30;

    protected static string|BackedEnum|null $navigationIcon = 'tabler-world-www';

    public static function getNavigationLabel(): string
    {
        return 'Subdomains';
    }

    public static function getModelLabel(): string
    {
        return 'subdomain';
    }

    public static function getNavigationBadge(): ?string
    {
        $server = Filament::getTenant();

        return $server instanceof Server ? GameSubdomain::query()->where('server_id', $server->id)->count() . ' / ' . GameSubdomains::limit($server) : null;
    }

    /** Once an admin has added a domain and the server may have at least one, and not while it is installing or moving. */
    public static function canAccess(): bool
    {
        $server = Filament::getTenant();

        return $server instanceof Server && !$server->isInConflictState() && once(fn () => DnsDomain::query()->exists())
            && (GameSubdomains::limit($server) > 0 || GameSubdomain::query()->where('server_id', $server->id)->exists())
            && parent::canAccess();
    }

    public static function form(Schema $schema): Schema
    {
        $domains = DnsDomain::query()->orderBy('name')->pluck('name', 'id')->all();

        return $schema->components([
            TextInput::make('name')
                ->required()
                ->maxLength(63)
                ->placeholder('play')
                ->suffix(fn (Get $get): string => '.' . ($domains[$get('domain_id')] ?? ''))
                ->dehydrateStateUsing(fn (?string $state): string => strtolower(trim((string) $state)))
                ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($error = GameSubdomains::nameError(strtolower(trim((string) $value)))) {
                        $fail($error);
                    }
                }),
            Select::make('domain_id')
                ->label('Domain')
                ->required()
                ->live()
                ->selectablePlaceholder(false)
                ->options($domains)
                ->default(array_key_first($domains))
                ->in(array_keys($domains))
                ->visible(count($domains) > 1),
        ]);
    }

    /** Where it points: the address and port players reach. */
    private static function target(GameSubdomain $subdomain): string
    {
        $allocation = $subdomain->server->allocation;

        return $allocation ? (Records::hostIp($subdomain->server) ?? $allocation->ip) . ':' . $allocation->port : 'No port';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['domain', 'server.allocation', 'server.node']))
            ->columns([
                TextColumn::make('address')
                    ->label('Address')
                    ->state(fn (GameSubdomain $subdomain): string => $subdomain->address())
                    ->fontFamily('mono')
                    ->copyable()
                    ->description(fn (GameSubdomain $subdomain): string => (ServerAddress::subdomains($subdomain->server)->count() > 1 && ServerAddress::primary($subdomain->server)?->id === $subdomain->id ? 'Primary domain, points to ' : 'Points to ') . self::target($subdomain)),
            ])
            ->recordActions([
                Action::make('primary')
                    ->label('Make primary')
                    ->icon('tabler-star')
                    ->visible(fn (GameSubdomain $record): bool => ServerAddress::subdomains($record->server)->count() > 1 && ServerAddress::primary($record->server)?->id !== $record->id)
                    ->authorize(fn (GameSubdomain $record): bool => (bool) user()?->can('update', $record))
                    ->action(function (GameSubdomain $record): void {
                        ServerAddress::choose($record->server, $record->id);
                        Notification::make()->title("{$record->address()} is now the primary domain")->success()->send();
                    }),
                DeleteAction::make()
                    ->using(function (GameSubdomain $record, DeleteAction $action): bool {
                        try {
                            app(GameSubdomains::class)->delete($record);
                        } catch (Throwable $exception) {
                            report($exception);
                            Notification::make()->title('Not removed')->body($exception->getMessage())->danger()->persistent()->send();
                            $action->cancel();
                        }

                        return true;
                    }),
            ])
            ->toolbarActions([
                CreateAction::make('new')
                    ->hiddenLabel()
                    ->icon('tabler-world-plus')
                    ->tooltip(fn (): string => self::full() ? 'This server has all the subdomains it may have' : 'Add a subdomain')
                    ->disabled(fn (): bool => self::full())
                    ->createAnother(false)
                    ->successNotificationTitle(null)
                    ->using(function (array $data, CreateAction $action): GameSubdomain {
                        /** @var Server $server */
                        $server = Filament::getTenant();
                        abort_if(self::full(), 403);
                        $domain = DnsDomain::query()->find($data['domain_id'] ?? null) ?? DnsDomain::query()->orderBy('name')->firstOrFail();

                        try {
                            [$subdomain, $note] = app(GameSubdomains::class)->create($server, $domain, (string) $data['name']);
                        } catch (Throwable $exception) {
                            report($exception);
                            Notification::make()->title('Not added')->body($exception->getMessage())->danger()->persistent()->send();
                            $action->halt();
                        }

                        Notification::make()->title("{$subdomain->address()} added")
                            ->body($note ?? 'DNS changes can take a few minutes to reach every player.')
                            ->status($note ? 'warning' : 'success')->send();

                        return $subdomain;
                    }),
            ])
            ->emptyStateHeading('No subdomains')
            ->emptyStateDescription('Give this server an easy address such as play.example.com. Players then join without typing an IP or port.');
    }

    private static function full(): bool
    {
        $server = Filament::getTenant();

        return !$server instanceof Server || GameSubdomain::query()->where('server_id', $server->id)->count() >= GameSubdomains::limit($server);
    }

    public static function getPages(): array
    {
        return ['index' => ListSubdomains::route('/')];
    }
}
