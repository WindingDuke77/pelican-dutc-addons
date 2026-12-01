<?php

namespace WindingDuke77\DutcNetwork\Filament\Admin\Resources\Domains;

use App\Filament\Admin\Resources\Servers\ServerResource;
use BackedEnum;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Throwable;
use WindingDuke77\DutcNetwork\Filament\Admin\Resources\Domains\Pages\ManageDomains;
use WindingDuke77\DutcNetwork\Models\DnsDomain;
use WindingDuke77\DutcNetwork\Services\Cloudflare;

/** The Cloudflare domains game subdomains go under. */
class DomainResource extends Resource
{
    protected static ?string $model = DnsDomain::class;

    // Not "domains": the official Subdomains plugin uses that.
    protected static ?string $slug = 'subdomain-domains';

    protected static string|BackedEnum|null $navigationIcon = 'tabler-world';

    public static function getNavigationLabel(): string
    {
        return 'Domains';
    }

    public static function getModelLabel(): string
    {
        return 'domain';
    }

    public static function getNavigationGroup(): ?string
    {
        return ServerResource::getNavigationGroup();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Domain')->required()->maxLength(191)->placeholder('example.com')
                ->helperText('A domain on Cloudflare that the token in Admin, Plugins, DUTC Network, Settings can edit. It can be a subdomain itself, such as games.example.com.'),
        ]);
    }

    /** Adds a domain after finding its Cloudflare zone; throws with a message for the admin when it cannot. */
    public static function add(string $name): DnsDomain
    {
        $name = strtolower(trim($name, " .\t\n"));
        if (!preg_match('/^([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z][a-z0-9-]*[a-z0-9]$/', $name)) {
            throw new \RuntimeException('Enter a domain such as example.com, without http:// or a path.');
        }
        if (DnsDomain::query()->where('name', $name)->exists()) {
            throw new \RuntimeException("$name is already added.");
        }

        return DnsDomain::query()->create(['name' => $name, 'zone_id' => app(Cloudflare::class)->zoneFor($name)]);
    }

    public static function table(Table $table): Table
    {
        $create = fn (string $name) => CreateAction::make($name)
            ->label('Add domain')
            ->hiddenLabel(false)
            ->button()
            ->icon('tabler-world-plus')
            ->createAnother(false)
            ->successNotificationTitle(null)
            ->using(function (array $data, CreateAction $action): DnsDomain {
                try {
                    $domain = self::add((string) $data['name']);
                } catch (Throwable $exception) {
                    Notification::make()->title('Not added')->body($exception->getMessage())->danger()->persistent()->send();
                    $action->halt();
                }
                Notification::make()->title("{$domain->name} added")->body('Servers can now have subdomains under it.')->success()->send();

                return $domain;
            });

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('subdomains'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Domain')->fontFamily('mono')->searchable(),
                TextColumn::make('subdomains_count')->label('Subdomains'),
                TextColumn::make('created_at')->label('Added')->since(),
            ])
            ->recordActions([
                DeleteAction::make()
                    ->label('Remove')
                    ->disabled(fn (DnsDomain $record): bool => $record->subdomains_count > 0)
                    ->tooltip(fn (DnsDomain $record): ?string => $record->subdomains_count > 0 ? 'Remove its subdomains first' : null)
                    ->modalDescription('Only the panel forgets it. Nothing changes on Cloudflare.')
                    ->using(fn (DnsDomain $record): bool => !$record->subdomains()->exists() && $record->delete()),
            ])
            ->toolbarActions([$create('add')])
            ->emptyStateHeading('No domains yet')
            ->emptyStateDescription(Cloudflare::configured()
                ? 'Add a domain on Cloudflare, then servers can have subdomains under it.'
                : 'First add a Cloudflare API token in Admin, Plugins, DUTC Network, Settings.')
            ->emptyStateActions([$create('addFirst')]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageDomains::route('/')];
    }
}
