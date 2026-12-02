<?php

namespace WindingDuke77\DutcGames\Filament\Admin\Resources\LibraryMods;

use App\Enums\EditorLanguages;
use App\Enums\TablerIcon;
use App\Filament\Admin\Resources\Eggs\EggResource;
use App\Filament\Components\Forms\Fields\MonacoEditor;
use App\Models\Egg;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Js;
use Livewire\Component;
use WindingDuke77\DutcGames\Filament\Admin\Resources\LibraryMods\Pages\ManageLibraryMods;
use WindingDuke77\DutcGames\Models\LibraryMod;
use WindingDuke77\DutcGames\Services\ModPresets;
use WindingDuke77\DutcGames\Services\ModRunner;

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
        // Pelican's editor freezes the page when two are shown at once, so only the picked script's editor is.
        $script = fn (string $which) => MonacoEditor::make("{$which}_script")->hiddenLabel()->language(EditorLanguages::shell)
            ->visible(fn (Get $get) => $get('shown') === $which)
            ->dehydratedWhenHidden()
            ->columnSpanFull();

        return $schema->columns(2)->components([
            TextInput::make('name')->required()->maxLength(191),
            Select::make('egg_ids')
                ->label('Offered to')
                ->multiple()
                ->options(fn () => Egg::query()->orderBy('name')->pluck('name', 'id'))
                ->searchable()
                ->placeholder('Every egg'),
            Textarea::make('description')->rows(2)->columnSpanFull(),
            Select::make('preset')
                ->options(ModPresets::options())
                ->placeholder('Pick a starting point')
                ->helperText('Fills in both scripts, replacing what is there. Then change the lines at the top of each script.')
                ->dehydrated(false)
                ->live()
                ->afterStateUpdated(function (?string $state, Select $component, Set $set, Component $livewire) {
                    if (!($preset = ModPresets::get($state))) {
                        return;
                    }
                    foreach ($preset as $which => $text) {
                        $set("{$which}_script", $text);
                        // Pelican's editor does not follow the form's value, so its text is set as well.
                        $id = preg_replace('/preset$/', "{$which}_script", $component->getId());
                        $livewire->js('document.getElementById(' . Js::from($id) . ')?.editor?.getModel().setValue(' . Js::from($text) . ')');
                    }
                })
                ->columnSpanFull(),
            ToggleButtons::make('shown')
                ->label('Script')
                ->options(['install' => 'Install script', 'uninstall' => 'Uninstall script'])
                ->inline()
                ->grouped()
                ->live()
                ->formatStateUsing(fn (?string $state) => $state ?? 'install')
                ->dehydrated(false)
                // Checked here because a hidden editor's own rules do not run.
                ->rule(fn (Get $get) => function (string $attribute, mixed $value, Closure $fail) use ($get) {
                    if (blank($get('install_script'))) {
                        $fail('Write an install script.');
                    }
                    foreach (['install', 'uninstall'] as $which) {
                        if (str_contains((string) $get("{$which}_script"), ModRunner::PLACEHOLDER)) {
                            $fail('Replace ' . ModRunner::PLACEHOLDER . " in the $which script with the real address.");
                        }
                    }
                })
                ->helperText('Bash, run as root in a separate container while the server is stopped, like the install script of an egg. The files of the server are in /mnt/server. curl, wget, unzip, tar, git and jq are there. A non-zero exit counts as failed. Without an uninstall script the Uninstall button is not shown.')
                ->columnSpanFull(),
            $script('install'),
            $script('uninstall'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->description(fn (LibraryMod $mod) => $mod->description),
                TextColumn::make('egg_ids')
                    ->label('Offered to')
                    ->formatStateUsing(fn (LibraryMod $mod) => $mod->egg_ids ? Egg::query()->whereIn('id', $mod->egg_ids)->pluck('name')->join(', ') : 'Every egg')
                    ->default('Every egg')
                    ->wrap(),
            ])
            ->recordActions([EditAction::make()->modalWidth('5xl'), DeleteAction::make()])
            ->emptyStateHeading('No mods yet')
            ->emptyStateDescription('Add a mod so users can install it from their server\'s Mod Library.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageLibraryMods::route('/')];
    }
}
