<?php

namespace WindingDuke77\DutcPanel\Filament\Admin\Pages;

use BackedEnum;
use Filament\Forms\Components\CodeEditor;
use Filament\Forms\Components\CodeEditor\Enums\Language;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;

/** Restyle and extend the panel with your own CSS and JavaScript. */
class Theming extends SettingsPage
{
    protected static ?string $slug = 'theming';

    protected static string|BackedEnum|null $navigationIcon = 'tabler-brush';

    /** Root Admins only: the JavaScript runs in every visitor's browser, Root Admins' included. */
    public static function canAccess(): bool
    {
        return (bool) user()?->isRootAdmin();
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        parent::save();
    }

    public function getSubheading(): ?string
    {
        return 'Your own CSS and JavaScript on every page. If something breaks, add ?dutc-safe=1 to the address to load a page without it.';
    }

    protected function defaults(): array
    {
        return ['custom_css' => '', 'custom_js' => '', 'custom_in_admin' => false, 'custom_on_login' => true];
    }

    protected function fields(): array
    {
        return [
            Section::make('Custom CSS')->schema([
                CodeEditor::make('custom_css')->hiddenLabel()->language(Language::Css),
            ]),
            Section::make('Custom JavaScript')
                ->description('Runs in every visitor\'s browser, signed in as them. Only add code you trust.')
                ->schema([CodeEditor::make('custom_js')->hiddenLabel()->language(Language::JavaScript)]),
            Section::make('Where')->columns()->schema([
                Toggle::make('custom_on_login')->label('On the sign-in pages'),
                Toggle::make('custom_in_admin')->label('In the admin area')
                    ->helperText('Off by default, so a broken script can never lock admins out.'),
            ]),
        ];
    }
}
