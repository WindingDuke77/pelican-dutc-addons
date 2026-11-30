<?php

namespace WindingDuke77\DutcPanel\Filament\Admin\Resources\EmailTemplates\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use WindingDuke77\DutcPanel\Filament\Admin\Resources\EmailTemplates\EmailTemplateResource;
use WindingDuke77\DutcPanel\Models\Setting;

class ManageEmailTemplates extends ManageRecords
{
    protected static string $resource = EmailTemplateResource::class;

    public function getSubheading(): ?string
    {
        return 'Rewrite the emails the panel sends, per language, inside a shared header and footer.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('layout')
                ->label('Header and footer')
                ->tooltip('Header and footer for every templated email')
                ->icon('tabler-layout-rows')
                ->authorize(fn () => (bool) user()?->can('update dutc_email_template'))
                ->fillForm(fn () => ['mail_header' => Setting::get('mail_header', ''), 'mail_footer' => Setting::get('mail_footer', '')])
                ->schema([
                    MarkdownEditor::make('mail_header')->label('Header')->helperText('Markdown, shown above every templated email.'),
                    MarkdownEditor::make('mail_footer')->label('Footer')->helperText('Markdown, shown below every templated email.'),
                ])
                ->action(function (array $data) {
                    Setting::put(['mail_header' => $data['mail_header'] ?? '', 'mail_footer' => $data['mail_footer'] ?? '']);
                    Notification::make()->title('Saved')->success()->send();
                }),
            CreateAction::make()->label('New template')->icon('tabler-plus'),
        ];
    }
}
