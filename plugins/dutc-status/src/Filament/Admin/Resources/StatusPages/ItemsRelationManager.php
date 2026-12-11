<?php

namespace WindingDuke77\DutcStatus\Filament\Admin\Resources\StatusPages;

use App\Models\Server;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;
use WindingDuke77\DutcStatus\Access;
use WindingDuke77\DutcStatus\Checker;
use WindingDuke77\DutcStatus\Filament\MaintenanceActions;
use WindingDuke77\DutcStatus\Models\Item;
use WindingDuke77\DutcStatus\Models\Page;

/**
 * What a page shows, under which names.
 *
 * @method Page getOwnerRecord()
 */
class ItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $title = 'What it shows';

    protected static ?string $modelLabel = 'check';

    private const KINDS = [
        'panel' => 'Panel', 'database' => 'Database', 'jobs' => 'Queue', 'node' => 'Node', 'files' => 'Node, file transfer',
        'server' => 'Server', 'http' => 'Web page', 'tcp' => 'Port',
    ];

    /** @param  Page  $ownerRecord */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) user()?->can('viewList dutc_status') || Access::owns(user(), $ownerRecord);
    }

    /** A person's page holds as many shown rows as its owner's limit. */
    private function full(): bool
    {
        $page = $this->getOwnerRecord();

        return !$page->isMain() && $page->items()->where('shown', true)->count() >= ($page->user ? Access::limits($page->user)['servers'] : 0);
    }

    /** @return array<int, string> servers the page's owner may add that are not on it yet, by their own names */
    private function addable(): array
    {
        $page = $this->getOwnerRecord();
        if (!$page->user) {
            return [];
        }

        return Server::query()->whereKey(Access::servers($page->user))->whereNotIn('id', $page->items()->whereNotNull('server_id')->select('server_id'))
            ->orderBy('name')->pluck('name', 'id')->all();
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        $custom = fn (?Item $record): bool => $record === null || $record->custom();
        $kind = fn (Get $get, ?Item $record): ?string => $record->kind ?? $get('kind');

        return $schema->components([
            Select::make('kind')->label('Check')->options(['http' => 'A web page', 'tcp' => 'A port'])->default('http')
                ->selectablePlaceholder(false)->required()->live()->hiddenOn('edit'),
            TextInput::make('label')->label('Name on the page')->required()->maxLength(100)
                ->helperText('Visitors see this, so leave out names of people and machines.'),
            TextInput::make('note')->label('Small text below it')->maxLength(191),
            TextInput::make('section')->label('Heading it goes under')->required()->maxLength(100)->default('Other')
                ->datalist(fn (): array => $this->getOwnerRecord()->items()->distinct()->orderBy('section')->pluck('section')->all()),
            TextInput::make('sort')->label('Order')->helperText('Lower comes first.')->numeric()->integer()->required()->default(5000),

            TextInput::make('target.url')->label('Address')->url()->required()->maxLength(500)->placeholder('https://example.com/')
                ->startsWith(['http://', 'https://'])->visible(fn (Get $get, ?Item $record): bool => $custom($record) && $kind($get, $record) === 'http'),
            TextInput::make('target.expect')->label('Answer code that means it works')->numeric()->integer()->minValue(100)->maxValue(599)->default(200)->required()
                ->visible(fn (Get $get, ?Item $record): bool => $custom($record) && $kind($get, $record) === 'http'),
            TextInput::make('target.host')->label('Host')->required()->maxLength(253)->placeholder('mail.example.com')->regex('/^[A-Za-z0-9.:-]+$/')
                ->visible(fn (Get $get, ?Item $record): bool => $custom($record) && $kind($get, $record) === 'tcp'),
            TextInput::make('target.port')->label('Port')->numeric()->integer()->minValue(1)->maxValue(65535)->required()
                ->visible(fn (Get $get, ?Item $record): bool => $custom($record) && $kind($get, $record) === 'tcp'),
            TextInput::make('target.starts')->label('Its greeting starts with')->maxLength(60)->placeholder('220')->helperText('Optional. A mail server says 220.')
                ->visible(fn (Get $get, ?Item $record): bool => $custom($record) && $kind($get, $record) === 'tcp'),

            Toggle::make('always_on')->label('Should always be running')->helperText('On: a stopped server counts as down. Off: it shows as Off.')
                ->visible(fn (?Item $record): bool => $record?->kind === 'server'),
            Toggle::make('answers')->label('Ask the game itself (Minecraft)')->helperText('Shows how many people play, and notices a server that runs but does not answer.')
                ->visible(fn (?Item $record): bool => $record?->kind === 'server'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['node', 'server']))
            ->defaultSort('sort')
            ->paginated([25, 50, 100])
            ->columns([
                TextColumn::make('label')->label('Name on the page')->searchable()
                    ->description(fn (Item $item): ?string => match ($item->kind) {
                        'server' => $item->server?->name,
                        'node', 'files' => $item->node?->name,
                        'http' => $item->target['url'] ?? null,
                        'tcp' => ($item->target['host'] ?? '') . ':' . ($item->target['port'] ?? ''),
                        default => null,
                    }),
                TextColumn::make('kind')->label('Check')->formatStateUsing(fn (string $state): string => self::KINDS[$state] ?? $state),
                TextColumn::make('section')->label('Heading')->sortable(),
                TextColumn::make('state')->label('Now')->badge()
                    ->state(fn (Item $item): string => !$item->shown ? 'Not checked' : match ($item->state) {
                        'up' => 'Working', 'down' => 'Down', 'off' => 'Off', 'starting' => 'Starting', 'maintenance' => 'Maintenance', default => 'Not known',
                    })
                    ->color(fn (string $state): string => ['Working' => 'success', 'Down' => 'danger', 'Starting' => 'warning', 'Maintenance' => 'info'][$state] ?? 'gray'),
                ToggleColumn::make('shown')->label('Shown')->disabled(fn (Item $item): bool => !user()?->can('update', $item) || (!$item->shown && $this->full()))
                    ->beforeStateUpdated(fn (Item $item, bool $state) => abort_if(!user()?->can('update', $item) || ($state && $this->full()), 403)),
            ])
            ->recordActions([
                EditAction::make(),
                // The panel's own rows come back by themselves; on a person's page a server can be taken off.
                DeleteAction::make()->visible(fn (Item $item): bool => $item->custom() || !$this->getOwnerRecord()->isMain()),
                // A server's own maintenance, for whoever may change the server.
                ...MaintenanceActions::make(),
            ])
            ->headerActions([
                // Checks of other addresses are for the panel's own page only.
                CreateAction::make('add')->label('Add a check')->hiddenLabel(false)->button()->icon('tabler-plus')->createAnother(false)
                    ->visible(fn (): bool => $this->getOwnerRecord()->isMain())
                    ->authorize(fn (): bool => (bool) user()?->can('create dutc_status'))
                    ->mutateDataUsing(fn (array $data): array => ['shown' => true] + $data),
                CreateAction::make('server')->label('Add a server')->modalHeading('Add a server')->hiddenLabel(false)->button()->icon('tabler-plus')->createAnother(false)
                    ->visible(fn (): bool => !$this->getOwnerRecord()->isMain())
                    ->authorize(fn (): bool => (bool) user()?->can('create dutc_status') || Access::owns(user(), $this->getOwnerRecord()))
                    ->disabled(fn (): bool => $this->full())
                    ->tooltip(fn (): ?string => $this->full() ? 'The page shows as many servers as it may.' : null)
                    ->schema([
                        Select::make('server_id')->label('Server')->required()->searchable()->live()
                            ->options(fn (): array => $this->addable())
                            ->rule(fn (): In => Rule::in(array_keys($this->addable())))
                            ->helperText('Your own servers, and those where you may "Show this server on their own status page".')
                            ->afterStateUpdated(function (Set $set, ?string $state): void {
                                // Runs before validation: only a server they may add, or the label would tell them another's egg.
                                $server = $state && array_key_exists((int) $state, $this->addable()) ? Server::query()->with('egg')->find($state) : null;
                                if ($server) {
                                    $set('label', mb_substr($server->egg->name, 0, 100));
                                    $set('answers', Checker::isMinecraft($server));
                                }
                            }),
                        TextInput::make('label')->label('Name on the page')->required()->maxLength(100)
                            ->helperText('Visitors see this. The server\'s own name is never shown.'),
                        TextInput::make('section')->label('Heading it goes under')->required()->maxLength(100)->default('Game servers'),
                        Toggle::make('always_on')->label('Should always be running')->helperText('On: a stopped server counts as down. Off: it shows as Off.'),
                        Toggle::make('answers')->label('Ask the game itself (Minecraft)'),
                    ])
                    ->before(function (CreateAction $action): void {
                        if ($this->full()) {
                            Notification::make()->title('The page shows as many servers as it may.')->warning()->send();
                            $action->halt();
                        }
                    })
                    ->mutateDataUsing(fn (array $data): array => ['kind' => 'server', 'shown' => true, 'sort' => 100 + (int) $data['server_id']] + $data),
            ]);
    }
}
