<?php

namespace WindingDuke77\DutcAdmin\Filament\Admin\Resources\RedactionRules\Pages;

use Closure;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\HtmlString;
use WindingDuke77\DutcAdmin\Filament\Admin\Resources\RedactionRules\RedactionRuleResource;
use WindingDuke77\DutcAdmin\Models\RedactionRule;

class ManageRedactionRules extends ManageRecords
{
    protected static string $resource = RedactionRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('test')
                ->label('Test a rule')
                ->icon('tabler-flask')
                ->color('gray')
                ->modalSubmitActionLabel('Test')
                ->schema([
                    Toggle::make('all')->label('Use all enabled rules')->live()
                        ->helperText('Off: test only the pattern below. On: run the sample through every enabled rule, as the audit log does.'),
                    TextInput::make('pattern')->label('Pattern (regular expression)')->maxLength(500)
                        ->required(fn (Get $get) => !$get('all'))->hidden(fn (Get $get) => (bool) $get('all'))
                        ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) {
                            if ($value !== null && !RedactionRule::isValid((string) $value)) {
                                $fail('That is not a valid regular expression.');
                            }
                        }),
                    TextInput::make('replacement')->default('[redacted]')->maxLength(100)->hidden(fn (Get $get) => (bool) $get('all')),
                    Textarea::make('sample')->label('Sample text')->required()->rows(3)->maxLength(5000)
                        ->placeholder('/login hunter2'),
                ])
                ->action(function (array $data, Action $action) {
                    $rules = $data['all']
                        ? RedactionRule::query()->where('enabled', true)->orderBy('id')->get(['pattern', 'replacement'])->toArray()
                        : [['pattern' => $data['pattern'], 'replacement' => $data['replacement'] ?? '[redacted]']];
                    $result = RedactionRule::apply($data['sample'], $rules);

                    Notification::make()
                        ->title($result === $data['sample'] ? 'Nothing was hidden' : 'Saved in the log as')
                        ->body(new HtmlString('<code style="white-space:pre-wrap">' . e($result) . '</code>'))
                        ->status($result === $data['sample'] ? 'warning' : 'success')
                        ->persistent()
                        ->send();

                    // Keep the form open with the same text, to try another pattern.
                    $action->halt();
                }),
            Action::make('restore')
                ->label('Restore basic rules')
                ->icon('tabler-restore')
                ->color('gray')
                ->authorize(fn () => (bool) user()?->can('create dutc_redaction_rule'))
                ->requiresConfirmation()
                ->modalDescription('Adds back any of the basic rules that were deleted. Rules you have, including edited ones, are left as they are.')
                ->action(function () {
                    $added = RedactionRule::addBasic();
                    Notification::make()
                        ->title($added ? "Added $added " . str('rule')->plural($added) : 'All the basic rules are already here')
                        ->success()
                        ->send();
                }),
            CreateAction::make()->label('New rule')->icon('tabler-plus'),
        ];
    }
}
