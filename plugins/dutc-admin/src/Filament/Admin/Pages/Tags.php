<?php

namespace WindingDuke77\DutcAdmin\Filament\Admin\Pages;

use App\Filament\Admin\Resources\Nodes\NodeResource;
use App\Models\Egg;
use App\Models\Node;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use WindingDuke77\DutcAdmin\Models\Package;

/**
 * Tags: every tag in use on nodes, eggs and packages, how often, and rename or remove one everywhere at once.
 * Pelican keeps tags as plain lists on each node and egg, so a tag exists while something uses it.
 */
class Tags extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'tags';

    protected static string|BackedEnum|null $navigationIcon = 'tabler-tags';

    protected string $view = 'dutc-admin::table-page';

    public static function getNavigationLabel(): string
    {
        return 'Tags';
    }

    public static function getNavigationGroup(): ?string
    {
        return NodeResource::getNavigationGroup();
    }

    public function getTitle(): string
    {
        return 'Tags';
    }

    public function getSubheading(): ?string
    {
        return 'Tags used on nodes (where packages may place servers), eggs and packages. Add tags on a node or egg; rename or remove them everywhere here.';
    }

    public static function canAccess(): bool
    {
        return (bool) user()?->can('update node') && (bool) user()?->can('update egg');
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => $this->rows())
            ->columns([
                TextColumn::make('name')->label('Name')->badge(),
                TextColumn::make('nodes')->label('Nodes'),
                TextColumn::make('eggs')->label('Eggs'),
                TextColumn::make('packages')->label('Packages'),
            ])
            ->recordActions([
                Action::make('rename')
                    ->icon('tabler-pencil')
                    ->schema([TextInput::make('name')->label('New name')->required()->maxLength(64)])
                    ->fillForm(fn (array $record) => ['name' => $record['name']])
                    ->action(function (array $record, array $data) {
                        $this->replace($record['name'], trim($data['name']));
                        Notification::make()->title("Renamed {$record['name']} to " . trim($data['name']))->success()->send();
                    }),
                Action::make('remove')
                    ->icon('tabler-trash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription(fn (array $record) => "Removes {$record['name']} from every node, egg and package. Packages that used it to pick nodes will pick from all nodes.")
                    ->action(function (array $record) {
                        $this->replace($record['name'], null);
                        Notification::make()->title("Removed {$record['name']}")->success()->send();
                    }),
            ])
            ->emptyStateHeading('No tags yet')
            ->emptyStateDescription('Add tags on a node or an egg.');
    }

    /** @return array<string, array{name: string, nodes: int, eggs: int, packages: int}> */
    private function rows(): array
    {
        $rows = [];
        foreach ($this->sources() as $column => [$model, $field]) {
            foreach ($model::query()->get(['id', $field]) as $item) {
                foreach (array_unique((array) $item->{$field}) as $tag) {
                    if (!is_string($tag) || $tag === '') {
                        continue;
                    }
                    $rows[$tag] ??= ['name' => $tag, 'nodes' => 0, 'eggs' => 0, 'packages' => 0];
                    $rows[$tag][$column]++;
                }
            }
        }
        ksort($rows, SORT_NATURAL | SORT_FLAG_CASE);

        return $rows;
    }

    /** Renames $from to $to on everything that has it, or removes it when $to is null. */
    private function replace(string $from, ?string $to): void
    {
        abort_unless(static::canAccess(), 403);

        foreach ($this->sources() as [$model, $field]) {
            $model::query()->get()->each(function (Model $item) use ($field, $from, $to) {
                $tags = (array) $item->{$field};
                if (!in_array($from, $tags, true)) {
                    return;
                }

                $tags = array_values(array_unique(array_filter(array_map(fn ($tag) => $tag === $from ? $to : $tag, $tags), fn ($tag) => $tag !== null)));
                $item->forceFill([$field => $tags])->save();
            });
        }

        // The list was read before this action ran; read it again so it shows the change.
        $this->flushCachedTableRecords();
    }

    /** @return array<string, array{0: class-string<Model>, 1: string}> */
    private function sources(): array
    {
        return array_filter([
            'nodes' => [Node::class, 'tags'],
            'eggs' => [Egg::class, 'tags'],
            'packages' => Schema::hasTable('dutc_packages') ? [Package::class, 'node_tags'] : null,
        ]);
    }
}
