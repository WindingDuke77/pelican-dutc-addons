<?php

namespace WindingDuke77\DutcPanel\Filament\Admin\Resources\EmailTemplates;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;
use WindingDuke77\DutcPanel\Filament\Admin\Resources\EmailTemplates\Pages\ManageEmailTemplates;
use WindingDuke77\DutcPanel\Mail\TemplateRenderer;
use WindingDuke77\DutcPanel\Models\EmailTemplate;

class EmailTemplateResource extends Resource
{
    protected static ?string $model = EmailTemplate::class;

    protected static ?string $slug = 'email-templates';

    protected static string|BackedEnum|null $navigationIcon = 'tabler-mail-cog';

    public static function getNavigationLabel(): string
    {
        return 'Email Templates';
    }

    public static function getModelLabel(): string
    {
        return 'email template';
    }

    public static function getNavigationGroup(): ?string
    {
        return trans('admin/dashboard.user');
    }

    /** @return array<string, string> the panel's emails, by notification class */
    public static function notifications(): array
    {
        return collect(glob(app_path('Notifications/*.php')) ?: [])
            ->map(fn (string $file) => 'App\\Notifications\\' . basename($file, '.php'))
            // DUTC Metrics' report only while that add-on is installed; class_exists below drops it otherwise.
            ->push(\WindingDuke77\DutcPanel\Notifications\NewSignIn::class, \WindingDuke77\DutcPanel\Notifications\TwoFactorReminder::class, 'WindingDuke77\DutcMetrics\Notifications\MonthlyReport')
            ->filter(fn (string $class) => class_exists($class) && method_exists($class, 'toMail'))
            ->mapWithKeys(fn (string $class) => [$class => Str::headline(class_basename($class))])
            ->sort()
            ->all();
    }

    /** @return array<string, string> the languages the panel ships */
    public static function locales(): array
    {
        return collect(glob(lang_path('*'), GLOB_ONLYDIR) ?: [])
            ->map(fn (string $dir) => basename($dir))
            ->mapWithKeys(fn (string $code) => [$code => class_exists(\Locale::class) ? \Locale::getDisplayName($code, 'en') . " ($code)" : $code])
            ->all();
    }

    public static function form(Schema $schema): Schema
    {
        $placeholders = collect(TemplateRenderer::PLACEHOLDERS)->map(fn (string $what, string $key) => '{{ ' . $key . ' }}: ' . $what)->implode('; ');

        return $schema->columns()->components([
            Select::make('notification')->label('Email')->options(static::notifications())->required()->native(false)
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get) => $rule->where('locale', $get('locale'))),
            Select::make('locale')->label('Language')->options(static::locales())->default(config('app.locale', 'en'))->required()->searchable()
                ->helperText('Users get the template in their own language, else the one in the panel\'s default language, else the panel\'s own email.'),
            TextInput::make('subject')->required()->maxLength(191)->columnSpanFull(),
            MarkdownEditor::make('body')->required()->columnSpanFull()
                ->default("{{ greeting }}\n\n{{ lines }}\n\n{{ button }}")
                ->helperText('Markdown. Placeholders: ' . $placeholders . '.'),
            Toggle::make('enabled')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('notification')->label('Email')->formatStateUsing(fn (string $state) => Str::headline(class_basename($state)))->sortable(),
                TextColumn::make('locale')->label('Language')->badge(),
                TextColumn::make('subject')->limit(60),
                IconColumn::make('enabled')->boolean(),
            ])
            ->recordActions([
                Action::make('preview')
                    ->label('Preview')
                    ->tooltip('Preview')
                    ->icon('tabler-eye')
                    ->modalHeading(fn (EmailTemplate $record) => $record->subject)
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->modalContent(fn (EmailTemplate $record) => static::preview($record)),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->emptyStateHeading('No email templates')
            ->emptyStateDescription('The panel sends its own wording until you add a template for an email.');
    }

    public static function preview(EmailTemplate $template): HtmlString
    {
        $mail = TemplateRenderer::render($template->subject, $template->body, [
            'name' => (string) user()?->username,
            'email' => (string) user()?->email,
            'panel' => (string) config('app.name'),
            'greeting' => 'Hello ' . user()?->username . '!',
            'lines' => 'This is where the panel\'s own text for this email goes.',
            'url' => url('/'),
            'action' => 'Open the panel',
        ]);

        // A sandboxed frame: the email's own styles cannot touch the admin page, and nothing in it can run.
        return new HtmlString('<iframe sandbox title="Email preview" srcdoc="' . e($mail['html']) . '" style="width: 100%; height: 60vh; border: 0; border-radius: 8px; background: #fff"></iframe>');
    }

    public static function getPages(): array
    {
        return ['index' => ManageEmailTemplates::route('/')];
    }
}
