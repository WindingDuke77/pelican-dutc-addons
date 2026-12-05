<?php

namespace WindingDuke77\DutcStatus\Filament\Admin\Resources\StatusPages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use WindingDuke77\DutcStatus\Access;
use WindingDuke77\DutcStatus\Models\Page;
use WindingDuke77\DutcStatus\Models\Post;

/**
 * Notices, problems and planned maintenance, written by hand. Visitors see them at the top of the page.
 *
 * @method Page getOwnerRecord()
 */
class PostsRelationManager extends RelationManager
{
    protected static string $relationship = 'posts';

    protected static ?string $title = 'Notices';

    protected static ?string $modelLabel = 'notice';

    /** @param  Page  $ownerRecord */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return config('dutc-status.posts') && ((bool) user()?->can('viewList dutc_status') || Access::owns(user(), $ownerRecord));
    }

    /** Times are typed and shown in the person's own time zone; Pelican keeps it on their account. */
    private static function zone(): string
    {
        return user()?->timezone ?? config('app.timezone');
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Radio::make('kind')->label('What it is')->required()->live()->default('notice')->hiddenOn('edit')->columnSpanFull()
                ->options(Post::KINDS)
                ->descriptions([
                    'notice' => 'News for visitors, shown until you take it down.',
                    'problem' => 'Something is wrong and you are on it. Add updates until it is fixed.',
                    'maintenance' => 'Planned work. Its rows count no down time and send no alerts while it lasts.',
                ]),
            TextInput::make('title')->label('Title')->required()->maxLength(120)->columnSpanFull(),
            Textarea::make('body')->label('Text')->maxLength(2000)->rows(3)->columnSpanFull(),
            DateTimePicker::make('starts_at')->label(fn (Get $get, ?Post $record): string => match ($record->kind ?? $get('kind')) {
                'maintenance' => 'Starts', 'problem' => 'Began', default => 'Shown from',
            })->required()->default(now())->seconds(false)->timezone(self::zone()),
            DateTimePicker::make('ends_at')->seconds(false)->timezone(self::zone())->after('starts_at')
                ->label(fn (Get $get, ?Post $record): string => match ($record->kind ?? $get('kind')) {
                    'maintenance' => 'Ends', 'problem' => 'Fixed at', default => 'Taken down at',
                })
                ->helperText(fn (Get $get, ?Post $record): ?string => ($record->kind ?? $get('kind')) === 'notice' ? 'Optional.' : null)
                ->required(fn (Get $get, ?Post $record): bool => ($record->kind ?? $get('kind')) === 'maintenance')
                ->hidden(fn (Get $get, ?Post $record): bool => $record === null && $get('kind') === 'problem'),
            CheckboxList::make('items')->label('Rows it is about')->helperText('None ticked is the whole page.')->columnSpanFull()->columns(2)
                ->options(fn (): array => $this->getOwnerRecord()->items()->where('shown', true)->orderBy('sort')->orderBy('id')->pluck('label', 'id')->all())
                ->in(fn (): array => $this->getOwnerRecord()->items()->pluck('id')->all())
                ->visible(fn (Get $get, ?Post $record): bool => ($record->kind ?? $get('kind')) !== 'notice'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('starts_at', 'desc')
            ->paginated([10, 25, 50])
            ->columns([
                TextColumn::make('title')->label('Title')->description(fn (Post $post): string => Post::KINDS[$post->kind] ?? $post->kind),
                TextColumn::make('state')->label('Now')->badge()
                    ->state(fn (Post $post): string => match (true) {
                        $post->ended() => $post->kind === 'problem' ? 'Fixed' : 'Over',
                        $post->starts_at->isFuture() => 'Planned',
                        default => $post->kind === 'problem' ? 'Open' : 'Shown',
                    })
                    ->color(fn (string $state): string => ['Open' => 'danger', 'Planned' => 'warning', 'Shown' => 'success'][$state] ?? 'gray'),
                TextColumn::make('starts_at')->label('From')->dateTime()->timezone(self::zone()),
                TextColumn::make('ends_at')->label('Until')->dateTime()->timezone(self::zone())->placeholder('Not set'),
                TextColumn::make('updates')->label('Updates')->state(fn (Post $post): int => count($post->updates ?? [])),
            ])
            ->recordActions([
                Action::make('update')->label('Add an update')->icon('tabler-message-plus')
                    ->authorize(fn (Post $record): bool => (bool) user()?->can('update', $record))
                    ->visible(fn (Post $record): bool => !$record->ended())
                    ->schema([Textarea::make('text')->label('Update')->required()->maxLength(1000)->rows(3)])
                    ->action(fn (Post $record, array $data) => $record->addUpdate($data['text'])),
                Action::make('end')->icon('tabler-check')->requiresConfirmation()
                    ->label(fn (Post $record): string => $record->kind === 'problem' ? 'Fixed' : 'End now')
                    ->authorize(fn (Post $record): bool => (bool) user()?->can('update', $record))
                    ->visible(fn (Post $record): bool => !$record->ended())
                    ->action(fn (Post $record) => $record->update(['ends_at' => now()] + ($record->starts_at->isFuture() ? ['starts_at' => now()] : []))),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->headerActions([
                CreateAction::make('post')->label('Write one')->hiddenLabel(false)->button()->icon('tabler-plus')->createAnother(false)
                    ->modalHeading('Write a notice')
                    ->authorize(fn (): bool => (bool) user()?->can('create dutc_status') || Access::owns(user(), $this->getOwnerRecord())),
            ]);
    }
}
