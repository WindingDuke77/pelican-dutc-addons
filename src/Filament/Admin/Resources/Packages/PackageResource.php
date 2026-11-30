<?php

namespace WindingDuke77\DutcAdmin\Filament\Admin\Resources\Packages;

use App\Enums\TablerIcon;
use App\Filament\Admin\Resources\Eggs\EggResource;
use App\Filament\Admin\Resources\Servers\Pages\EditServer;
use App\Models\Egg;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use WindingDuke77\DutcAdmin\Filament\Admin\Resources\Packages\Pages\ManagePackages;
use WindingDuke77\DutcAdmin\Models\Package;
use WindingDuke77\DutcAdmin\Services\ServerMaker;
use Throwable;

/** Game packages: save a game, image and limits once, then create servers from it. */
class PackageResource extends Resource
{
    protected static ?string $model = Package::class;

    protected static ?string $slug = 'packages';

    protected static string|BackedEnum|null $navigationIcon = TablerIcon::Package;

    protected static ?int $navigationSort = 3;

    public static function getNavigationLabel(): string
    {
        return 'Packages';
    }

    public static function getModelLabel(): string
    {
        return 'package';
    }

    public static function getNavigationGroup(): ?string
    {
        return EggResource::getNavigationGroup();
    }

    public static function form(Schema $schema): Schema
    {
        $mib = fn (string $name, string $label) => TextInput::make($name)->label($label)->numeric()->minValue(0)->default(0)->suffix('MiB')->helperText('0 means unlimited.');

        return $schema->columns(2)->components([
            TextInput::make('name')->required()->maxLength(191),
            Select::make('egg_id')->label('Game (egg)')->options(fn () => Egg::query()->orderBy('name')->pluck('name', 'id'))->searchable()->required()->live(),
            Textarea::make('description')->columnSpanFull()->rows(2),
            Select::make('image')
                ->label('Docker image')
                ->helperText('Leave empty to use the egg\'s first image.')
                ->options(fn (Get $get) => array_flip((array) (Egg::query()->find($get('egg_id'))?->docker_images ?? [])))
                ->placeholder('Egg default'),
            TextInput::make('cpu')->label('CPU')->numeric()->minValue(0)->default(0)->suffix('%')->helperText('100 is one core. 0 means unlimited.'),
            $mib('memory', 'Memory'),
            $mib('disk', 'Disk'),
            TextInput::make('backup_limit')->label('Backups')->numeric()->minValue(0)->default(0),
            TextInput::make('database_limit')->label('Databases')->numeric()->minValue(0)->default(0),
            TextInput::make('allocation_limit')->label('Extra ports')->numeric()->minValue(0)->default(0),
            TagsInput::make('node_tags')->label('Node tags')->helperText('Only nodes with these tags are used. Leave empty for any node.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->description(fn (Package $package) => $package->description),
                TextColumn::make('egg.name')->label('Game'),
                TextColumn::make('cpu')->label('CPU')->formatStateUsing(fn (int $state) => $state ? "$state %" : 'Unlimited'),
                TextColumn::make('memory')->formatStateUsing(fn (int $state) => $state ? number_format($state) . ' MiB' : 'Unlimited'),
                TextColumn::make('disk')->formatStateUsing(fn (int $state) => $state ? number_format($state) . ' MiB' : 'Unlimited'),
                TextColumn::make('backup_limit')->label('Backups'),
            ])
            ->recordActions([
                static::createServerAction(),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->emptyStateHeading('No game packages')
            ->emptyStateDescription('Create one to reuse the same configuration for every new server of this type.');
    }

    private static function createServerAction(): Action
    {
        return Action::make('createServer')
            ->label('Create server')
            ->icon(TablerIcon::ServerBolt)
            ->color('primary')
            ->modalHeading(fn (Package $package) => "New server from {$package->name}")
            ->modalDescription('The panel picks a node with room and its first free port, then installs the server.')
            ->authorize(fn () => (bool) user()?->can('create server'))
            ->schema([
                TextInput::make('name')->label('Server name')->required()->maxLength(191),
                Select::make('owner_id')->label('Owner')->options(fn () => User::query()->orderBy('username')->pluck('username', 'id'))->searchable()->required(),
            ])
            ->action(function (Package $package, array $data) {
                try {
                    $server = app(ServerMaker::class)->fromPackage($package, $data['name'], (int) $data['owner_id']);
                } catch (Throwable $exception) {
                    report($exception);
                    Notification::make()->title('The server was not created')->body($exception->getMessage())->danger()->send();

                    return;
                }

                Notification::make()
                    ->title("Created {$server->name}")
                    ->body('It is installing now.')
                    ->actions([Action::make('open')->label('Open')->url(EditServer::getUrl(['record' => $server]))])
                    ->success()
                    ->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePackages::route('/'),
        ];
    }
}
