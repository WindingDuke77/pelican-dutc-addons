<?php

namespace WindingDuke77\DutcAdmin\Filament\Admin\Resources\SwitchGroups;

use App\Enums\TablerIcon;
use App\Filament\Admin\Resources\Eggs\EggResource;
use App\Models\Egg;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use WindingDuke77\DutcAdmin\Filament\Admin\Resources\SwitchGroups\Pages\ManageSwitchGroups;
use WindingDuke77\DutcAdmin\Models\SwitchGroup;

/** Egg Switching: which games a server owner may switch their server to, from Server Details. */
class SwitchGroupResource extends Resource
{
    protected static ?string $model = SwitchGroup::class;

    protected static ?string $slug = 'egg-switching';

    protected static string|BackedEnum|null $navigationIcon = TablerIcon::ArrowsExchange;

    protected static ?int $navigationSort = 4;

    public static function getNavigationLabel(): string
    {
        return 'Egg Switching';
    }

    public static function getModelLabel(): string
    {
        return 'switch group';
    }

    public static function getNavigationGroup(): ?string
    {
        return EggResource::getNavigationGroup();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(191)->helperText('For example "Minecraft Java".'),
            Select::make('egg_ids')
                ->label('Eggs')
                ->multiple()
                ->options(fn () => Egg::query()->orderBy('name')->pluck('name', 'id'))
                ->searchable()
                ->required()
                ->minItems(2)
                ->helperText('A server using any of these eggs may switch to any other egg in the group.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('egg_ids')
                    ->label('Eggs')
                    ->formatStateUsing(fn (SwitchGroup $record) => Egg::query()->whereIn('id', $record->egg_ids ?? [])->orderBy('name')->pluck('name')->join(', '))
                    ->wrap(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->emptyStateHeading('No switch groups')
            ->emptyStateDescription('Add a group to let server owners switch between its eggs on the Server Details page.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageSwitchGroups::route('/')];
    }
}
