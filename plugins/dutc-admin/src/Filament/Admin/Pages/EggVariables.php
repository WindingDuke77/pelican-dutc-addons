<?php

namespace WindingDuke77\DutcAdmin\Filament\Admin\Pages;

use App\Filament\Admin\Resources\Eggs\EggResource;
use App\Models\Egg;
use App\Models\EggVariable;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;

/** Egg Variables: find which eggs use a startup variable and change it on many eggs at once. */
class EggVariables extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'egg-variables';

    protected static string|BackedEnum|null $navigationIcon = 'tabler-variable';

    protected string $view = 'dutc-admin::table-page';

    public static function getNavigationLabel(): string
    {
        return 'Egg Variables';
    }

    public static function getNavigationGroup(): ?string
    {
        return EggResource::getNavigationGroup();
    }

    public function getTitle(): string
    {
        return 'Egg Variables';
    }

    public function getSubheading(): ?string
    {
        return 'Find which eggs use a startup variable and change it on many eggs at once. New defaults apply to servers created after the change.';
    }

    public static function canAccess(): bool
    {
        return (bool) user()?->can('update egg');
    }

    public function table(Table $table): Table
    {
        $rulesOf = fn (EggVariable $variable): array => is_string($variable->rules) ? explode('|', $variable->rules) : (array) $variable->rules;
        // Looked up by id: EggVariable's own "egg" relation is not a plain belongs-to in Pelican.
        $eggs = Egg::query()->get(['id', 'name', 'tags'])->keyBy('id');
        $eggName = fn (EggVariable $variable): string => $eggs[$variable->egg_id]->name ?? '?';

        return $table
            ->query(EggVariable::query())
            ->defaultSort('env_variable')
            ->paginated([25, 50, 100])
            ->columns([
                TextColumn::make('egg_id')->label('Egg')->formatStateUsing(fn (EggVariable $variable) => $eggName($variable))->sortable(),
                TextColumn::make('env_variable')->label('Env variable')->description(fn (EggVariable $variable) => $variable->name)->sortable()->searchable(),
                TextColumn::make('default_value')->label('Default')->placeholder('None')->limit(30)->tooltip(fn (EggVariable $variable) => $variable->default_value),
                TextColumn::make('dutc_rules')->label('Rules')->state(fn (EggVariable $variable) => implode('|', $rulesOf($variable)))->limit(40)->color('gray'),
                ToggleColumn::make('user_viewable')->disabled(fn () => !static::canAccess())->label('Users see'),
                ToggleColumn::make('user_editable')->disabled(fn () => !static::canAccess())->label('Users edit'),
                TextColumn::make('dutc_tags')->label('Tags')->state(fn (EggVariable $variable) => $eggs[$variable->egg_id]->tags ?? [])->badge()->color('gray'),
            ])
            ->filters([
                SelectFilter::make('egg_id')->label('Egg')->options(fn () => Egg::query()->orderBy('name')->pluck('name', 'id'))->searchable(),
                SelectFilter::make('env_variable')->label('Variable')->options(fn () => EggVariable::query()->distinct()->orderBy('env_variable')->pluck('env_variable', 'env_variable'))->searchable(),
            ])
            ->toolbarActions([
                BulkAction::make('dutc_set_default')->authorize(fn () => static::canAccess())
                    ->label('Set default')
                    ->icon('tabler-pencil')
                    ->schema([TextInput::make('value')->label('New default value')->helperText('Leave empty for no default.')])
                    ->action(function (Collection $variables, array $data) use ($rulesOf, $eggName) {
                        $value = $data['value'] ?? null;
                        $skipped = [];

                        foreach ($variables as $variable) {
                            // Only where the egg's own rules accept it, so servers can still be created.
                            if (Validator::make(['value' => $value], ['value' => $rulesOf($variable)])->fails()) {
                                $skipped[] = $eggName($variable) . " ({$variable->env_variable})";

                                continue;
                            }

                            $variable->forceFill(['default_value' => $value])->save();
                        }

                        Notification::make()
                            ->title('Updated ' . ($variables->count() - count($skipped)) . ' of ' . $variables->count())
                            ->body($skipped ? 'Its rules refuse that value on: ' . implode(', ', $skipped) : null)
                            ->status($skipped ? 'warning' : 'success')
                            ->send();
                    }),
                BulkAction::make('dutc_show')->authorize(fn () => static::canAccess())->label('Users see and edit')->icon('tabler-eye')
                    ->action(fn (Collection $variables) => $this->setAccess($variables, true, true)),
                BulkAction::make('dutc_lock')->authorize(fn () => static::canAccess())->label('Users see, cannot edit')->icon('tabler-lock')
                    ->action(fn (Collection $variables) => $this->setAccess($variables, true, false)),
                BulkAction::make('dutc_hide')->authorize(fn () => static::canAccess())->label('Hidden from users')->icon('tabler-eye-off')
                    ->action(fn (Collection $variables) => $this->setAccess($variables, false, false)),
            ]);
    }

    /** @param Collection<int, EggVariable> $variables */
    private function setAccess(Collection $variables, bool $see, bool $edit): void
    {
        foreach ($variables as $variable) {
            $variable->forceFill(['user_viewable' => $see, 'user_editable' => $edit])->save();
        }

        Notification::make()->title("Updated {$variables->count()} variables")->success()->send();
    }
}
