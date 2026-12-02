<?php

namespace WindingDuke77\DutcGames\Filament\Admin\Resources\LibraryMods;

use App\Enums\TablerIcon;
use App\Filament\Admin\Resources\Eggs\EggResource;
use App\Models\Egg;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use InvalidArgumentException;
use WindingDuke77\DutcGames\Filament\Admin\Resources\LibraryMods\Pages\ManageLibraryMods;
use WindingDuke77\DutcGames\Models\LibraryMod;
use WindingDuke77\DutcGames\Services\ModScript;

class LibraryModResource extends Resource
{
    protected static ?string $model = LibraryMod::class;

    protected static ?string $slug = 'mods';

    protected static string|BackedEnum|null $navigationIcon = TablerIcon::Puzzle;

    protected static ?int $navigationSort = 5;

    public static function getNavigationLabel(): string
    {
        return 'Mods';
    }

    public static function getModelLabel(): string
    {
        return 'mod';
    }

    public static function getNavigationGroup(): ?string
    {
        return EggResource::getNavigationGroup();
    }

    public static function form(Schema $schema): Schema
    {
        $safe = fn () => function (string $attribute, mixed $value, Closure $fail) {
            if (!LibraryMod::safePath((string) $value)) {
                $fail('Use a plain name inside the server folder, without ".." or a leading slash.');
            }
        };

        $script = fn () => function (string $attribute, mixed $value, Closure $fail) {
            try {
                ModScript::parse((string) $value);
            } catch (InvalidArgumentException $exception) {
                $fail($exception->getMessage());
            }
        };

        return $schema->columns(2)->components([
            TextInput::make('name')->required()->maxLength(191),
            TextInput::make('download_url')->label('Download address')->required()->url()->startsWith(['https://'])->maxLength(1024),
            Textarea::make('description')->rows(2)->columnSpanFull(),
            TextInput::make('file_name')->label('Save as')->required()->maxLength(191)->rule($safe)->helperText('For example sodium-0.5.jar'),
            TextInput::make('folder')->default('mods')->required()->maxLength(191)->rule($safe)->helperText('mods for Forge and Fabric, plugins for Paper and Spigot.'),
            Select::make('egg_ids')
                ->label('Offered to')
                ->multiple()
                ->options(fn () => Egg::query()->orderBy('name')->pluck('name', 'id'))
                ->searchable()
                ->placeholder('Every egg')
                ->columnSpanFull(),
            Textarea::make('install_script')->label('Install script')->rows(4)->rule($script)->columnSpanFull()
                ->helperText('Optional, run after the download. ' . ModScript::HELP . ' Console commands are skipped while the server is off.'),
            Textarea::make('uninstall_script')->label('Uninstall script')->rows(4)->rule($script)->columnSpanFull()
                ->helperText('Optional, run when a user clicks Uninstall. The file above is deleted afterwards.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->description(fn (LibraryMod $mod) => $mod->description),
                TextColumn::make('folder')->formatStateUsing(fn (LibraryMod $mod) => $mod->folder . '/' . $mod->file_name),
                TextColumn::make('egg_ids')
                    ->label('Offered to')
                    ->formatStateUsing(fn (LibraryMod $mod) => $mod->egg_ids ? Egg::query()->whereIn('id', $mod->egg_ids)->pluck('name')->join(', ') : 'Every egg')
                    ->default('Every egg')
                    ->wrap(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->emptyStateHeading('No mods yet')
            ->emptyStateDescription('Add a mod so users can install it from their server\'s Mod Library.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageLibraryMods::route('/')];
    }
}
