<?php

namespace WindingDuke77\DutcStatus\Filament\Admin\Resources\Users;

use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use WindingDuke77\DutcStatus\Access;
use WindingDuke77\DutcStatus\Filament\Admin\Resources\StatusPages\StatusPageResource;
use WindingDuke77\DutcStatus\Models\Page;
use WindingDuke77\DutcStatus\Models\Person;

/**
 * Admin, Users, a person: their status pages, and whether they may have them and how many.
 *
 * @method User getOwnerRecord()
 */
class StatusPagesRelationManager extends RelationManager
{
    protected static string $relationship = 'dutcStatusPages';

    protected static ?string $title = 'Status pages';

    protected static string|BackedEnum|null $icon = 'tabler-heartbeat';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) user()?->can('viewList dutc_status');
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->description(function (): string {
                $person = $this->getOwnerRecord();
                if (!Access::mayHave($person)) {
                    return 'May not have status pages now, so their pages are not shown.';
                }
                $limits = Access::limits($person);

                return "May have {$limits['pages']} " . str('page')->plural($limits['pages']) . ", each showing up to {$limits['servers']} " . str('server')->plural($limits['servers']) . '.';
            })
            ->paginated(false)
            ->columns([
                TextColumn::make('title')->label('Page'),
                TextColumn::make('address')->label('Address')->state(fn (Page $page): string => $page->url())->fontFamily('mono')->url(fn (Page $page): string => $page->url(), true),
                TextColumn::make('disabled')->label('Turned off')->badge()->formatStateUsing(fn (bool $state): string => $state ? 'Yes' : 'No')
                    ->color(fn (bool $state): string => $state ? 'warning' : 'gray'),
            ])
            ->recordActions([
                Action::make('open')->label('Edit')->icon('tabler-pencil')->url(fn (Page $page): string => StatusPageResource::getUrl('edit', ['record' => $page])),
                DeleteAction::make(),
            ])
            ->headerActions([
                Action::make('limits')->label('Change for this person')->button()->hiddenLabel(false)->icon('tabler-adjustments')
                    ->authorize(fn (): bool => (bool) user()?->can('update dutc_status'))
                    ->fillForm(function (): array {
                        $person = Person::query()->find($this->getOwnerRecord()->id);

                        return ['allowed' => match ($person?->allowed) { true => 'yes', false => 'no', default => 'panel' }, 'pages' => $person?->pages, 'servers' => $person?->servers];
                    })
                    ->schema([
                        Radio::make('allowed')->label('May have status pages')->required()->options([
                            'panel' => 'As Admin, Plugins, DUTC Status, Settings says', 'yes' => 'Yes', 'no' => 'No, and their pages are not shown',
                        ]),
                        TextInput::make('pages')->label('Pages')->numeric()->integer()->minValue(0)->maxValue(100)
                            ->placeholder(fn (): string => (string) config('dutc-status.pages'))->helperText('Empty: as the settings say.'),
                        TextInput::make('servers')->label('Servers per page')->numeric()->integer()->minValue(1)->maxValue(500)
                            ->placeholder(fn (): string => (string) config('dutc-status.servers'))->helperText('Empty: as the settings say. Lower: the last ones are hidden within a minute.'),
                    ])
                    ->action(function (array $data): void {
                        $person = $this->getOwnerRecord();
                        Person::query()->updateOrCreate(['user_id' => $person->id], [
                            'allowed' => ['yes' => true, 'no' => false][$data['allowed']] ?? null,
                            'pages' => filled($data['pages']) ? (int) $data['pages'] : null,
                            'servers' => filled($data['servers']) ? (int) $data['servers'] : null,
                        ]);
                        Page::query()->where('user_id', $person->id)->get()->each->forget();
                        Notification::make()->title('Saved')->success()->send();
                    }),
            ]);
    }
}
