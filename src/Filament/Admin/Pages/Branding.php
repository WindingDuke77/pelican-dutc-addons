<?php

namespace WindingDuke77\DutcPanel\Filament\Admin\Pages;

use App\Facades\Activity;
use App\Helpers\ProcessEnv;
use App\Traits\EnvironmentWriterTrait;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Storage;

/** Everything that makes the panel look like yours, on one page. Saved to .env like Pelican's own Settings. */
class Branding extends Page implements HasSchemas
{
    use EnvironmentWriterTrait;
    use InteractsWithForms;

    protected static ?string $slug = 'branding';

    protected static string|BackedEnum|null $navigationIcon = 'tabler-palette';

    protected string $view = 'dutc-panel::branding';

    /** Upload field => [variable read as a URL by Pelican or this add-on, variable that remembers the uploaded file] */
    private const FILES = [
        'logo' => ['APP_LOGO', 'WHITELABEL_LOGO_FILE'],
        'logo_dark' => ['WHITELABEL_LOGO_DARK', 'WHITELABEL_LOGO_DARK_FILE'],
        'favicon' => ['APP_FAVICON', 'WHITELABEL_FAVICON_FILE'],
    ];

    // No SVG: an uploaded SVG can carry script and is served from the panel's own address.
    private const IMAGES = ['image/png', 'image/jpeg', 'image/webp', 'image/gif'];

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) user()?->can('view settings');
    }

    public function getSubheading(): ?string
    {
        return 'Your name, logos, colour and footer on every page, the login page and e-mails.'
            // Without this the Save button is simply missing (common on Docker, where .env may be read-only).
            . (is_writable(App::environmentFilePath()) ? '' : ' The panel cannot write its .env file, so nothing here can be saved: set the WHITELABEL_ values in the server environment instead.');
    }

    public function mount(): void
    {
        $this->form->fill($this->current());
    }

    public function form(Schema $schema): Schema
    {
        $upload = fn (string $name, string $label, array $types = self::IMAGES) => FileUpload::make($name)
            ->label($label)
            ->image()
            ->acceptedFileTypes($types)
            ->maxSize(2048)
            ->disk('public')
            ->directory('whitelabel')
            ->visibility('public');

        // A value set in the server environment (Docker) wins over .env, so it is shown but cannot be edited here.
        $env = fn (Field $field): Field => ProcessEnv::only(array_flip(self::FILES[$field->getName()] ?? [$field->getName()]))
            ? $field->disabled()->hint('Set by the server environment')->hintIcon('tabler-lock')
            : $field;

        return $schema
            ->statePath('data')
            ->disabled(fn () => !$this->canSave())
            ->components([
                Section::make('Name and logo')->columns()->schema([
                    $env(TextInput::make('APP_NAME')->label('Panel name')->required()->maxLength(191)
                        ->helperText('Shown in the browser tab, the sidebar when there is no logo, and e-mails.')),
                    $env(TextInput::make('WHITELABEL_LOGO_HEIGHT')->label('Logo height')->placeholder('2rem')
                        ->regex('/^\d+(\.\d+)?(rem|px)$/')->helperText('For example 2rem or 40px.')),
                    $env($upload('logo', 'Logo')->helperText('PNG, JPG, WebP or GIF, up to 2 MB. Empty shows the panel name.')),
                    $env($upload('logo_dark', 'Logo for dark mode')->helperText('Optional. Used in dark mode instead of the logo.')),
                    $env($upload('favicon', 'Browser tab icon', [...self::IMAGES, 'image/x-icon', 'image/vnd.microsoft.icon'])
                        ->helperText('ICO or PNG, square. Empty uses Pelican\'s icon.')),
                ]),
                Section::make('Colour')->schema([
                    $env(ColorPicker::make('WHITELABEL_PRIMARY')->label('Brand colour')->hex()->regex('/^#[0-9a-fA-F]{6}$/')
                        ->helperText('Buttons, links and highlights. Empty keeps the theme\'s colour.')),
                ]),
                Section::make('Footer')->columns()->schema([
                    $env(TextInput::make('WHITELABEL_FOOTER_TEXT')->label('Footer text')->maxLength(191)
                        ->placeholder('© {year} ' . config('app.name'))->helperText('{year} becomes the current year.')),
                    $env(TextInput::make('WHITELABEL_FOOTER_URL')->label('Footer link')->url()->rule('starts_with:https://,http://')->maxLength(255)
                        ->placeholder('https://example.com')->helperText('Optional. Where the footer text links to.')),
                    $env(Toggle::make('WHITELABEL_POWERED_BY')->label('Show "Powered by Pelican"')->columnSpanFull()
                        ->helperText('A credit to Pelican, the free software (AGPL-3.0) the panel runs on.')),
                ]),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('save')
                ->label('Save')
                ->tooltip('Save')
                ->icon('tabler-device-floppy')
                ->keyBindings(['mod+s'])
                ->authorize(fn () => $this->canSave())
                ->action(fn () => $this->save()),
        ];
    }

    public function save(): void
    {
        abort_unless($this->canSave(), 403);

        $state = $this->form->getState(); // also moves new uploads into whitelabel/ on the public disk
        $before = $this->current();
        $disk = Storage::disk('public');
        $values = [];
        $changes = [];

        foreach ($state as $key => $value) {
            $value = is_bool($value) ? $value : (blank($value) ? null : (string) $value);
            if ($value === $before[$key]) {
                continue;
            }

            $changes[$key] = ['old' => $this->asText($before[$key]), 'new' => $this->asText($value)];

            if (isset(self::FILES[$key])) {
                [$urlKey, $fileKey] = self::FILES[$key];
                $values[$fileKey] = $value ?? '';
                // Clearing the favicon goes back to Pelican's own icon rather than none.
                $values[$urlKey] = $value ? $disk->url($value) : ($key === 'favicon' ? '/pelican.ico' : '');

                if ($before[$key] && $disk->exists($before[$key])) {
                    $disk->delete($before[$key]);
                }

                continue;
            }

            $values[$key] = $this->asText($value);
        }

        // Values set by the real process environment (Docker) cannot be changed in .env.
        $locked = array_keys(array_diff_key($values, ProcessEnv::except($values)));
        if ($values = ProcessEnv::except($values)) {
            $this->writeToEnvironment($values);
            Activity::event('audit:settings.update')->property(['changes' => $changes, 'count' => count($changes)])->log();
        }

        Notification::make()
            ->title($changes ? 'Branding saved' : 'Nothing changed')
            ->body($locked ? 'Set by the server environment, so not changed here: ' . implode(', ', $locked) : null)
            ->status($locked ? 'warning' : 'success')
            ->send();

        $this->redirect(static::getUrl());
    }

    /** @return array<string, string|bool|null> the saved values, in the form's own field names */
    private function current(): array
    {
        $blankToNull = fn ($value) => blank($value) ? null : (string) $value;

        return [
            'APP_NAME' => $blankToNull(config('app.name')),
            'WHITELABEL_LOGO_HEIGHT' => $blankToNull(config('dutc-panel.logo_height')),
            'logo' => $blankToNull(config('dutc-panel.logo_file')),
            'logo_dark' => $blankToNull(config('dutc-panel.logo_dark_file')),
            'favicon' => $blankToNull(config('dutc-panel.favicon_file')),
            'WHITELABEL_PRIMARY' => $blankToNull(config('dutc-panel.primary')),
            'WHITELABEL_FOOTER_TEXT' => $blankToNull(config('dutc-panel.footer_text')),
            'WHITELABEL_FOOTER_URL' => $blankToNull(config('dutc-panel.footer_url')),
            'WHITELABEL_POWERED_BY' => (bool) config('dutc-panel.powered_by', true),
        ];
    }

    private function asText(mixed $value): string
    {
        return is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
    }

    private function canSave(): bool
    {
        return (bool) user()?->can('update settings') && is_writable(App::environmentFilePath());
    }
}
