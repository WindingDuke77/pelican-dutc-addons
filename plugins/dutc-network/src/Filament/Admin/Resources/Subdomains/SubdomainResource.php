<?php

namespace WindingDuke77\DutcNetwork\Filament\Admin\Resources\Subdomains;

use App\Filament\Admin\Resources\Servers\Pages\EditServer;
use App\Filament\Admin\Resources\Servers\ServerResource;
use App\Models\Server;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Throwable;
use WindingDuke77\DutcNetwork\Filament\Admin\Resources\Subdomains\Pages\ManageSubdomains;
use WindingDuke77\DutcNetwork\Models\DnsDomain;
use WindingDuke77\DutcNetwork\Models\GameSubdomain;
use WindingDuke77\DutcNetwork\Services\Cloudflare;
use WindingDuke77\DutcNetwork\Subdomains\GameSubdomains;
use WindingDuke77\DutcNetwork\Subdomains\Records;

/** Every game subdomain, the domains they go under and each server's limit. */
class SubdomainResource extends Resource
{
    protected static ?string $model = GameSubdomain::class;

    protected static ?string $slug = 'game-subdomains';

    protected static string|BackedEnum|null $navigationIcon = 'tabler-world-www';

    public static function getNavigationLabel(): string
    {
        return 'Subdomains';
    }

    public static function getModelLabel(): string
    {
        return 'subdomain';
    }

    public static function getNavigationGroup(): ?string
    {
        return ServerResource::getNavigationGroup();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['domain', 'server.allocation', 'server.node']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('address')->label('Address')->fontFamily('mono')->copyable()
                    ->state(fn (GameSubdomain $subdomain): string => $subdomain->address())
                    ->searchable(query: fn (Builder $query, string $search) => $query->where('name', 'like', '%' . strtolower($search) . '%')),
                TextColumn::make('server.name')->label('Server')
                    ->url(fn (GameSubdomain $subdomain): string => EditServer::getUrl(['record' => $subdomain->server_id]))
                    ->description(fn (GameSubdomain $subdomain): string => ($a = $subdomain->server->allocation)
                        ? 'Points to ' . (Records::hostIp($subdomain->server) ?? $a->ip) . ':' . $a->port : 'No port'),
                TextColumn::make('created_at')->label('Added')->since(),
            ])
            ->recordActions([
                Action::make('resync')
                    ->label('Write records again')
                    ->icon('tabler-refresh')
                    ->authorize(fn (GameSubdomain $record): bool => (bool) user()?->can('update', $record))
                    ->action(function (GameSubdomain $record): void {
                        try {
                            $note = app(Records::class)->sync($record);
                            Notification::make()->title("Records written for {$record->address()}")->body($note)->status($note ? 'warning' : 'success')->send();
                        } catch (Throwable $exception) {
                            Notification::make()->title('Not written')->body($exception->getMessage())->danger()->persistent()->send();
                        }
                    }),
                DeleteAction::make()
                    ->using(function (GameSubdomain $record, DeleteAction $action): bool {
                        try {
                            app(GameSubdomains::class)->delete($record);
                        } catch (Throwable $exception) {
                            Notification::make()->title('Not removed')->body($exception->getMessage())->danger()->persistent()->send();
                            $action->cancel();
                        }

                        return true;
                    }),
            ])
            ->toolbarActions([
                CreateAction::make('new')
                    ->label('Add subdomain')
                    ->createAnother(false)
                    ->successNotificationTitle(null)
                    ->visible(fn (): bool => DnsDomain::query()->exists())
                    ->schema([
                        Select::make('server_id')->label('Server')->required()->searchable()
                            ->getSearchResultsUsing(fn (string $search): array => Server::query()->whereLike("name", "%$search%")->limit(50)->pluck('name', 'id')->all())
                            ->getOptionLabelUsing(fn ($value): ?string => Server::query()->find($value)?->name),
                        TextInput::make('name')->required()->maxLength(63)->placeholder('play')
                            ->helperText('Admins may go over a server\'s limit.'),
                        Select::make('domain_id')->label('Domain')->required()->selectablePlaceholder(false)
                            ->options(fn (): array => DnsDomain::query()->orderBy('name')->pluck('name', 'id')->all())
                            ->default(fn () => DnsDomain::query()->orderBy('name')->value('id')),
                    ])
                    ->using(function (array $data, CreateAction $action): GameSubdomain {
                        try {
                            [$subdomain, $note] = app(GameSubdomains::class)->create(
                                Server::query()->findOrFail($data['server_id']), DnsDomain::query()->findOrFail($data['domain_id']), (string) $data['name'],
                            );
                        } catch (Throwable $exception) {
                            Notification::make()->title('Not added')->body($exception->getMessage())->danger()->persistent()->send();
                            $action->halt();
                        }

                        Notification::make()->title("{$subdomain->address()} added")->body($note)->status($note ? 'warning' : 'success')->send();

                        return $subdomain;
                    }),
            ])
            ->emptyStateHeading('No subdomains yet')
            ->emptyStateDescription(fn (): string => match (true) {
                !Cloudflare::configured() => 'First add a Cloudflare API token in Admin, Plugins, DUTC Network, Settings.',
                GameSubdomains::inPlugin() > 0 => 'The Subdomains plugin still has some: Move them here with the button above.',
                !DnsDomain::query()->exists() => 'Add a domain on Cloudflare in Admin, Domains, then servers can have subdomains under it.',
                default => 'Server owners add them on their server\'s Subdomains page, up to its limit, which is set on the server\'s admin page, Subdomains tab.',
            });
    }

    /** The move from the Subdomains plugin, above the table while it still has subdomains. */
    public static function headerActions(): array
    {
        return [
            Action::make('moveFromPlugin')
                ->label(fn (): string => 'Move ' . GameSubdomains::inPlugin() . ' from the Subdomains plugin')
                ->icon('tabler-transfer')
                ->color('warning')
                ->visible(fn (): bool => GameSubdomains::inPlugin() > 0 && (bool) user()?->can('create dutc_subdomain'))
                ->requiresConfirmation()
                ->modalHeading('Move subdomains from the Subdomains plugin')
                ->modalDescription('Its domains, subdomains and per-server limits move here, and each subdomain gets its egg\'s records (Subdomain Records). Players keep the same addresses. Afterwards the Subdomains plugin has none left and can be uninstalled.')
                ->modalSubmitActionLabel('Move them')
                ->action(function (): void {
                    try {
                        $lines = app(GameSubdomains::class)->moveFromPlugin();
                        Notification::make()->title('Moved')->body(implode(' ', $lines))->success()->persistent()->send();
                    } catch (Throwable $exception) {
                        report($exception);
                        Notification::make()->title('Not moved')->body($exception->getMessage())->danger()->persistent()->send();
                    }
                }),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ManageSubdomains::route('/')];
    }
}
