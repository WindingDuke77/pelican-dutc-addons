<?php

namespace WindingDuke77\DutcAdmin\Filament\Admin;

use App\Enums\TablerIcon;
use App\Filament\Admin\Resources\Servers\Pages\EditServer;
use App\Models\Server;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use WindingDuke77\DutcAdmin\Filament\Admin\Resources\Packages\PackageResource;
use WindingDuke77\DutcAdmin\Models\Package;
use WindingDuke77\DutcAdmin\Services\ServerMaker;
use Throwable;

/** Clone and Create Package buttons on the admin server page. */
final class ServerHeaderActions
{
    /** @return array<Action> */
    public static function make(): array
    {
        return [
            Action::make('dutc_clone')
                ->label('Clone')
                ->tooltip('Clone')
                ->icon('tabler-copy')
                ->color('gray')
                ->authorize(fn () => (bool) user()?->can('create server'))
                ->modalHeading(fn (Server $server) => "Clone {$server->name}")
                ->modalDescription('A new server with the same game, image, startup settings and limits, on the first free port (same node first). Files, databases and backups are not copied.')
                ->fillForm(fn (Server $server) => ['name' => "{$server->name} (copy)", 'owner_id' => $server->owner_id])
                ->schema([
                    TextInput::make('name')->label('Server name')->required()->maxLength(191),
                    Select::make('owner_id')->label('Owner')->options(fn () => User::query()->orderBy('username')->pluck('username', 'id'))->searchable()->required(),
                ])
                ->modalSubmitActionLabel('Clone')
                ->action(function (Server $server, array $data) {
                    try {
                        $copy = app(ServerMaker::class)->cloneOf($server, $data['name'], (int) $data['owner_id']);
                    } catch (Throwable $exception) {
                        report($exception);
                        Notification::make()->title('The server was not cloned')->body($exception->getMessage())->danger()->send();

                        return;
                    }

                    Notification::make()->title("Created {$copy->name}")->body('It is installing now.')->success()
                        ->actions([Action::make('open')->label('Open')->url(EditServer::getUrl(['record' => $copy]))])
                        ->send();
                }),

            Action::make('dutc_create_package')
                ->label('Create Package')
                ->tooltip('Create Package')
                ->icon(TablerIcon::Package)
                ->color('gray')
                ->authorize(fn () => (bool) user()?->can('create dutc_package'))
                ->modalHeading('Create a package from this server')
                ->modalDescription('Saves its game, image and limits as a package, so new servers can be made the same way from Packages.')
                ->fillForm(fn (Server $server) => ['name' => $server->name])
                ->schema([
                    TextInput::make('name')->label('Package name')->required()->maxLength(191),
                    Textarea::make('description')->rows(2),
                ])
                ->modalSubmitActionLabel('Create package')
                ->action(function (Server $server, array $data) {
                    Package::query()->create([
                        'name' => $data['name'],
                        'description' => $data['description'] ?? null,
                        'egg_id' => $server->egg_id,
                        'image' => $server->image,
                        'cpu' => $server->cpu,
                        'memory' => $server->memory,
                        'disk' => $server->disk,
                        'database_limit' => (int) $server->database_limit,
                        'allocation_limit' => (int) $server->allocation_limit,
                        'backup_limit' => (int) $server->backup_limit,
                        'node_tags' => [],
                    ]);

                    Notification::make()->title("Package {$data['name']} created")->success()
                        ->actions([Action::make('open')->label('Packages')->url(PackageResource::getUrl())])
                        ->send();
                }),
        ];
    }
}
