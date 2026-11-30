<?php

namespace WindingDuke77\DutcAdmin\Filament\Admin\Resources\SwitchGroups\Pages;

use App\Helpers\ProcessEnv;
use App\Traits\EnvironmentWriterTrait;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\App;
use WindingDuke77\DutcAdmin\Filament\Admin\Resources\SwitchGroups\SwitchGroupResource;

class ManageSwitchGroups extends ManageRecords
{
    use EnvironmentWriterTrait;

    protected static string $resource = SwitchGroupResource::class;

    public function getSubheading(): ?string
    {
        return config('dutc-admin.egg_switching')
            ? 'Switching is on: server owners can switch between the eggs in a group on Server Details.'
            : 'Switching is off for every server, so nothing below applies. Your groups are kept and come back when you turn it on. Admins can always switch.';
    }

    protected function getHeaderActions(): array
    {
        $on = (bool) config('dutc-admin.egg_switching');
        // A read-only .env (common on Docker), or a value set by the server environment, cannot be changed here.
        $locked = !is_writable(App::environmentFilePath()) || ProcessEnv::has('DUTC_EGG_SWITCHING');

        return [
            Action::make('toggle')
                ->label($on ? 'Turn switching off' : 'Let users switch eggs')
                ->tooltip($locked
                    ? 'Set DUTC_EGG_SWITCHING to true or false in the server environment; the panel cannot change it here.'
                    : ($on ? 'Turn switching off' : 'Let users switch eggs'))
                ->disabled($locked)
                ->icon($on ? 'tabler-toggle-right' : 'tabler-toggle-left')
                ->color($on ? 'success' : 'gray')
                ->requiresConfirmation()
                // It writes .env, like Pelican's Settings page, so it needs the same permission.
                ->authorize(fn () => (bool) user()?->can('update settings'))
                ->action(function () use ($on) {
                    $this->writeToEnvironment(['DUTC_EGG_SWITCHING' => $on ? 'false' : 'true']);
                    // A cached config would otherwise keep the old value.
                    \Illuminate\Support\Facades\Artisan::call('config:clear');
                    Notification::make()->title($on ? 'Switching is off' : 'Switching is on')->success()->send();
                    $this->redirect(static::getUrl());
                }),
            CreateAction::make()->label('New group'),
        ];
    }
}
