<?php

namespace WindingDuke77\DutcNetwork\Filament\Admin\Resources\Servers;

use App\Models\Server;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Throwable;
use WindingDuke77\DutcNetwork\Models\DnsDomain;
use WindingDuke77\DutcNetwork\Models\GameSubdomain;
use WindingDuke77\DutcNetwork\Subdomains\GameSubdomains;
use WindingDuke77\DutcNetwork\Subdomains\Records;

/**
 * The Subdomains tab on a server's admin page: its subdomains, and how many its users may add.
 *
 * @method Server getOwnerRecord()
 */
class SubdomainsRelationManager extends RelationManager
{
    protected static string $relationship = 'dutcSubdomains';

    protected static ?string $title = 'Subdomains';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) user()?->can('viewList dutc_subdomain');
    }

    private function limitText(): string
    {
        $server = $this->getOwnerRecord();
        $own = DB::table('dutc_subdomain_limits')->where('server_id', $server->id)->exists();

        return 'Subdomains (limit: ' . GameSubdomains::limit($server) . ($own ? '' : ', the default') . ')';
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(fn (): string => $this->limitText())
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['domain', 'server.allocation', 'server.node']))
            ->columns([
                TextColumn::make('address')->label('Address')->fontFamily('mono')->copyable()
                    ->state(fn (GameSubdomain $subdomain): string => $subdomain->address())
                    ->description(fn (GameSubdomain $subdomain): string => ($a = $subdomain->server->allocation)
                        ? 'Points to ' . (Records::hostIp($subdomain->server) ?? $a->ip) . ':' . $a->port : 'No port'),
            ])
            ->headerActions([
                Action::make('limit')
                    ->label('Change limit')
                    ->icon('tabler-adjustments')
                    ->button()
                    ->color('gray')
                    ->authorize(fn (): bool => (bool) user()?->can('update dutc_subdomain'))
                    ->modalWidth('md')
                    ->fillForm(fn (): array => ['limit' => DB::table('dutc_subdomain_limits')->where('server_id', $this->getOwnerRecord()->id)->value('limit')])
                    ->schema([
                        TextInput::make('limit')->label('Subdomains this server\'s users may add')
                            ->numeric()->integer()->minValue(0)->maxValue(100)
                            ->placeholder((string) config('dutc-network.subdomain_limit', 0))
                            ->helperText('Leave it empty for the default, ' . (int) config('dutc-network.subdomain_limit', 0) . ', set in Admin, Plugins, DUTC Network, Settings. Admins can always add more here.'),
                    ])
                    ->action(function (array $data): void {
                        $server = $this->getOwnerRecord();
                        if (($data['limit'] ?? null) === null || $data['limit'] === '') {
                            DB::table('dutc_subdomain_limits')->where('server_id', $server->id)->delete();
                        } else {
                            DB::table('dutc_subdomain_limits')->updateOrInsert(['server_id' => $server->id], ['limit' => max(0, min(100, (int) $data['limit'])), 'created_at' => now(), 'updated_at' => now()]);
                        }
                        Notification::make()->title('Limit saved')->body('This server may now have ' . GameSubdomains::limit($server) . '.')->success()->send();
                    }),
                CreateAction::make()
                    ->label('Add subdomain')
                    ->hiddenLabel(false)
                    ->button()
                    ->icon('tabler-world-plus')
                    ->createAnother(false)
                    ->successNotificationTitle(null)
                    ->visible(fn (): bool => DnsDomain::query()->exists())
                    ->schema([
                        TextInput::make('name')->required()->maxLength(63)->placeholder('play'),
                        Select::make('domain_id')->label('Domain')->required()->selectablePlaceholder(false)
                            ->options(fn (): array => DnsDomain::query()->orderBy('name')->pluck('name', 'id')->all())
                            ->default(fn () => DnsDomain::query()->orderBy('name')->value('id')),
                    ])
                    ->using(function (array $data, CreateAction $action): GameSubdomain {
                        try {
                            [$subdomain, $note] = app(GameSubdomains::class)->create($this->getOwnerRecord(), DnsDomain::query()->findOrFail($data['domain_id']), (string) $data['name']);
                        } catch (Throwable $exception) {
                            Notification::make()->title('Not added')->body($exception->getMessage())->danger()->persistent()->send();
                            $action->halt();
                        }
                        Notification::make()->title("{$subdomain->address()} added")->body($note)->status($note ? 'warning' : 'success')->send();

                        return $subdomain;
                    }),
            ])
            ->recordActions([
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
            ->emptyStateHeading('No subdomains')
            ->emptyStateDescription(fn (): string => DnsDomain::query()->exists()
                ? 'Add one here, or the server\'s users can add their own on its Subdomains page, up to its limit.'
                : 'First add a domain in Admin, Domains.');
    }
}
