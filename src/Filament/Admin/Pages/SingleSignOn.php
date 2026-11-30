<?php

namespace WindingDuke77\DutcPanel\Filament\Admin\Pages;

use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;

/** Lets a billing system such as WHMCS sign its clients straight into the panel. */
class SingleSignOn extends SettingsPage
{
    protected static ?string $slug = 'single-sign-on';

    protected static string|BackedEnum|null $navigationIcon = 'tabler-login-2';

    public static function getNavigationLabel(): string
    {
        return 'Single Sign-On';
    }

    public function getTitle(): string
    {
        return 'Single Sign-On';
    }

    public static function getNavigationGroup(): ?string
    {
        return trans('admin/dashboard.advanced');
    }

    public function getSubheading(): ?string
    {
        return 'Clients click "Log in to panel" in WHMCS (or another billing system) and arrive signed in.';
    }

    protected function defaults(): array
    {
        return ['sso_enabled' => false, 'sso_admins' => false, 'sso_ttl' => '60'];
    }

    protected function fields(): array
    {
        $endpoint = url('/api/application/dutc/sso');
        $steps = implode("\n", [
            '1. In Application API, create a key and give it Read & Write on "dutc_sso".',
            '2. Your billing module asks for a link: POST ' . $endpoint . ' with the key as a Bearer token and one of user (panel user id), email or external_id. Add redirect (a path such as /server/abcd1234) to open a page.',
            '3. It sends the client\'s browser to the "url" it gets back. The link works once and expires after the lifetime above.',
            'Single sign-on skips the panel\'s two-factor check, because the billing system has already signed the client in.',
        ]);

        return [
            Section::make()->columns()->schema([
                Toggle::make('sso_enabled')->label('Allow single sign-on')->columnSpanFull(),
                Toggle::make('sso_admins')->label('Also into admin accounts')
                    ->helperText('Off is safer: a leaked API key could otherwise sign anyone in as an admin.'),
                TextInput::make('sso_ttl')->label('Link lifetime (seconds)')->numeric()->minValue(10)->maxValue(600)->required(),
            ]),
            Section::make('How to connect a billing system')->schema([
                TextEntry::make('steps')->hiddenLabel()->state($steps)->extraAttributes(['style' => 'white-space: pre-line']),
                TextEntry::make('example')->label('Example')->fontFamily('mono')->copyable()->state(
                    'curl -X POST ' . $endpoint . " -H 'Authorization: Bearer YOUR_KEY' -H 'Accept: application/json' -d 'email=client@example.com'"
                ),
            ]),
        ];
    }
}
