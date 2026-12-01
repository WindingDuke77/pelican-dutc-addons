<?php

namespace WindingDuke77\DutcAdmin\Filament\Admin\Resources\Locations;

use App\Filament\Admin\Resources\Nodes\NodeResource;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use WindingDuke77\DutcAdmin\Filament\Admin\Resources\Locations\Pages\ManageLocations;
use WindingDuke77\DutcAdmin\Models\Location;

class LocationResource extends Resource
{
    protected static ?string $model = Location::class;

    protected static ?string $slug = 'locations';

    protected static string|BackedEnum|null $navigationIcon = 'tabler-map-pin';

    protected static ?string $recordTitleAttribute = 'short';

    public static function getNavigationLabel(): string
    {
        return 'Locations';
    }

    public static function getModelLabel(): string
    {
        return 'location';
    }

    public static function getNavigationGroup(): ?string
    {
        return NodeResource::getNavigationGroup();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('short')->label('Name')->required()->maxLength(60)->alphaDash()->unique(ignoreRecord: true)
                ->helperText('A short code, for example uk or us-east.'),
            TextInput::make('description')->maxLength(191),
            Select::make('nodes')->label('Nodes')->multiple()->preload()->columnSpanFull()
                // A node can only be in one location, so nodes placed elsewhere are not offered. Only id and name are
                // read: Filament lists them with DISTINCT, which PostgreSQL refuses on nodes' json columns.
                ->relationship('nodes', 'name', fn (Builder $query, ?Location $record) => $query->select(['nodes.id', 'nodes.name'])->whereNotIn(
                    'nodes.id',
                    DB::table('dutc_admin_location_node')->when($record, fn ($q) => $q->where('location_id', '!=', $record->id))->pluck('node_id'),
                )),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('short')->label('Name')->searchable()->sortable(),
                TextColumn::make('description')->placeholder('None'),
                TextColumn::make('nodes_count')->label('Nodes')->counts('nodes'),
                TextColumn::make('servers')->label('Servers')->state(fn (Location $record) => $record->serverCount()),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->emptyStateHeading('No locations')
            ->emptyStateDescription('Group nodes by where they are, for example uk or us-east.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageLocations::route('/')];
    }
}
