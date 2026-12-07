<?php

namespace WindingDuke77\DutcAdmin\Filament\Admin\Resources\RedactionRules;

use App\Enums\TablerIcon;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use WindingDuke77\DutcAdmin\Filament\Admin\Resources\RedactionRules\Pages\ManageRedactionRules;
use WindingDuke77\DutcAdmin\Models\RedactionRule;

class RedactionRuleResource extends Resource
{
    protected static ?string $model = RedactionRule::class;

    protected static ?string $slug = 'redaction-rules';

    protected static string|BackedEnum|null $navigationIcon = TablerIcon::EyeOff;

    public static function getNavigationLabel(): string
    {
        return 'Redaction Rules';
    }

    public static function getModelLabel(): string
    {
        return 'redaction rule';
    }

    public static function getNavigationGroup(): ?string
    {
        return trans('admin/dashboard.advanced');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(191)->helperText('For example "Login passwords".'),
            TextInput::make('pattern')
                ->label('Pattern (regular expression)')
                ->required()
                ->maxLength(500)
                ->helperText('Matching text is replaced before an audit log entry is saved. Example: (?i)(?<=/login )\S+ hides what follows /login.')
                ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) {
                    if (!RedactionRule::isValid((string) $value)) {
                        $fail('That is not a valid regular expression.');
                    }
                }),
            TextInput::make('replacement')->default('[redacted]')->required()->maxLength(100),
            Toggle::make('enabled')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('pattern')->fontFamily('mono')->limit(50)->tooltip(fn (RedactionRule $record): string => $record->pattern),
                TextColumn::make('replacement'),
                IconColumn::make('enabled')->boolean(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->emptyStateHeading('No redaction rules')
            ->emptyStateDescription('Add a rule to keep passwords and other secrets out of the audit log. Entries already saved are not changed.')
            ->defaultSort('id');
    }

    public static function getPages(): array
    {
        return ['index' => ManageRedactionRules::route('/')];
    }
}
