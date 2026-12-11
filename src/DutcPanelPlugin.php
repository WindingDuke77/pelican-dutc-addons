<?php

namespace WindingDuke77\DutcPanel;

use App\Contracts\Plugins\HasPluginSettings;
use App\Helpers\ProcessEnv;
use App\Traits\EnvironmentWriterTrait;
use Filament\Contracts\Plugin;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Panel;
use Filament\Schemas\Components\Section;
use WindingDuke77\DutcPanel\Auth\TwoFactorRule;
use WindingDuke77\DutcPanel\Filament\Admin\Pages\SingleSignOn;
use WindingDuke77\DutcPanel\Filament\Admin\Pages\Theming;
use WindingDuke77\DutcPanel\Filament\Admin\Pages\TwoFactorReport;
use WindingDuke77\DutcPanel\Filament\Admin\Resources\Emails\EmailResource;
use WindingDuke77\DutcPanel\Filament\Admin\Resources\EmailTemplates\EmailTemplateResource;

class DutcPanelPlugin implements HasPluginSettings, Plugin
{
    use EnvironmentWriterTrait;

    /** Settings form field => the .env key config/dutc-panel.php reads it from. */
    private const SETTINGS = [
        'branding' => 'DUTC_PANEL_BRANDING',
        'theming' => 'DUTC_PANEL_THEMING',
        'sso' => 'DUTC_PANEL_SSO',
        'email_templates' => 'DUTC_PANEL_EMAIL_TEMPLATES',
        'email_log' => 'DUTC_PANEL_EMAIL_LOG',
        'email_log_days' => 'DUTC_EMAIL_LOG_DAYS',
        'email_confirm_minutes' => 'DUTC_EMAIL_CONFIRM_MINUTES',
        'login_lock' => 'DUTC_PANEL_LOGIN_LOCK',
        'login_attempts' => 'DUTC_PANEL_LOGIN_ATTEMPTS',
        'login_lock_minutes' => 'DUTC_PANEL_LOGIN_LOCK_MINUTES',
        'new_signin_email' => 'DUTC_PANEL_NEW_SIGNIN_EMAIL',
        'twofa_rule' => 'DUTC_PANEL_2FA_RULE',
        'twofa_grace_days' => 'DUTC_PANEL_2FA_GRACE_DAYS',
    ];

    /** Number fields: [least, most]. */
    private const NUMBERS = ['email_log_days' => [1, 365], 'email_confirm_minutes' => [1, 120], 'login_attempts' => [3, 20], 'login_lock_minutes' => [1, 1440], 'twofa_grace_days' => [1, 90]];

    /** Choice fields: the values allowed, the first being the default. */
    private const CHOICES = ['twofa_rule' => ['off', 'admins', 'everyone']];

    public function getId(): string
    {
        return 'dutc-panel';
    }

    public function register(Panel $panel): void
    {
        if (config('dutc-panel.branding')) {
            Whitelabel::register($panel);
        }

        if (TwoFactorRule::rule() !== 'off') {
            $panel->authMiddleware([TwoFactorRule::class]);
        }

        if ($panel->getId() === 'admin') {
            $on = fn (string $key, string $class): ?string => config("dutc-panel.$key") ? $class : null;

            $panel
                ->pages(array_values(array_filter([
                    $on('theming', Theming::class),
                    $on('sso', SingleSignOn::class),
                    TwoFactorRule::rule() !== 'off' ? TwoFactorReport::class : null,
                ])))
                ->resources(array_values(array_filter([
                    $on('email_templates', EmailTemplateResource::class),
                    $on('email_log', EmailResource::class),
                ])));
        }
    }

    public function boot(Panel $panel): void {}

    public function getSettingsFormData(): array
    {
        return collect(self::SETTINGS)->mapWithKeys(fn (string $env, string $key) => [$key => config("dutc-panel.$key")])->all();
    }

    public function getSettingsForm(): array
    {
        return [
            Section::make('Parts')
                ->description('A part that is off is not shown and does nothing. Its saved data is kept for when it is turned on again.')
                ->columns()
                ->schema([
                    Toggle::make('branding')->label('Branding')->helperText('Off leaves Pelican\'s own name, logo and footer.'),
                    Toggle::make('theming')->label('Theming (your own CSS and JavaScript)'),
                    Toggle::make('sso')->label('Single Sign-On')->helperText('Off also turns off the sign-on API and links.'),
                    Toggle::make('email_templates')->label('E-mail templates')->helperText('Off sends Pelican\'s own e-mails.'),
                    Toggle::make('email_log')->label('E-mail log')->live(),
                ]),
            Section::make('E-mail log')
                ->visible(fn ($get) => (bool) $get('email_log'))
                ->columns()
                ->schema([
                    TextInput::make('email_log_days')->label('Keep entries for (days)')
                        ->numeric()->integer()->minValue(1)->maxValue(365)->required(),
                    TextInput::make('email_confirm_minutes')->label('Show as failed when not sent after (minutes)')
                        ->numeric()->integer()->minValue(1)->maxValue(120)->required(),
                ]),
            Section::make('Sign-in protection')
                ->description('Covers the panel\'s password sign-in. Single sign-on, OAuth and passkeys skip it.')
                ->columns()
                ->schema([
                    Toggle::make('login_lock')->label('Lock an account after wrong passwords')->live(),
                    Toggle::make('new_signin_email')->label('E-mail users who sign in from a new browser'),
                    TextInput::make('login_attempts')->label('Wrong passwords in 15 minutes before the lock')
                        ->visible(fn ($get) => (bool) $get('login_lock'))
                        ->numeric()->integer()->minValue(3)->maxValue(20)->required(),
                    TextInput::make('login_lock_minutes')->label('Lock for (minutes)')
                        ->visible(fn ($get) => (bool) $get('login_lock'))
                        ->numeric()->integer()->minValue(1)->maxValue(1440)->required(),
                ]),
            Section::make('2FA rules')
                ->description('A gentler way to bring in two-factor sign-in. Users get a banner and reminder e-mails, then can only open their profile until it is on. A group Pelican\'s own "2FA required" setting covers is left to Pelican.')
                ->columns()
                ->schema([
                    Select::make('twofa_rule')->label('Who must use 2FA')->live()->native(false)->selectablePlaceholder(false)
                        ->options(['off' => 'Off', 'admins' => 'Admins', 'everyone' => 'Everyone'])
                        ->helperText('Off shows and enforces nothing.'),
                    TextInput::make('twofa_grace_days')->label('Days to turn it on')
                        ->visible(fn ($get) => in_array($get('twofa_rule'), ['admins', 'everyone'], true))
                        ->helperText('Counted for each user from when the rule first covers them. 1 to 90.')
                        ->numeric()->integer()->minValue(1)->maxValue(90)->required(),
                ]),
        ];
    }

    public function saveSettings(array $data): void
    {
        $values = [];
        foreach (self::SETTINGS as $field => $env) {
            $value = $data[$field] ?? null;
            if (isset(self::NUMBERS[$field])) {
                // Hidden fields are not sent, so a missing number keeps what is set now.
                [$min, $max] = self::NUMBERS[$field];
                $values[$env] = (string) max($min, min($max, (int) ($value ?: config("dutc-panel.$field"))));
            } elseif (isset(self::CHOICES[$field])) {
                $values[$env] = in_array($value, self::CHOICES[$field], true) ? $value : self::CHOICES[$field][0];
            } else {
                $values[$env] = $value ? 'true' : 'false';
            }
        }

        // A value the server environment sets (Docker) cannot be changed in .env, so it is named instead.
        $locked = array_keys(array_diff_key($values, ProcessEnv::except($values)));
        if ($writable = ProcessEnv::except($values)) {
            $this->writeToEnvironment($writable);
        }

        // Pages turned on or off show from the next page load, as when Pelican enables a plugin.
        foreach (Filament::getPanels() as $panel) {
            $panel->clearCachedComponents();
        }

        Notification::make()
            ->title('Settings saved')
            ->body($locked ? 'Set by the server environment, so not changed here: ' . implode(', ', $locked) : null)
            ->status($locked ? 'warning' : 'success')
            ->send();
    }
}
