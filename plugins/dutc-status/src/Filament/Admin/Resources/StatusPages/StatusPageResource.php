<?php

namespace WindingDuke77\DutcStatus\Filament\Admin\Resources\StatusPages;

use App\Filament\Admin\Resources\Servers\ServerResource;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use WindingDuke77\DutcStatus\Access;
use WindingDuke77\DutcStatus\Filament\Admin\Resources\StatusPages\Pages\EditStatusPage;
use WindingDuke77\DutcStatus\Filament\Admin\Resources\StatusPages\Pages\ListStatusPages;
use WindingDuke77\DutcStatus\Filament\PageForm;
use WindingDuke77\DutcStatus\Models\Page;

/** Every status page: the panel's own and people's. */
class StatusPageResource extends Resource
{
    protected static ?string $model = Page::class;

    protected static ?string $slug = 'status-pages';

    protected static string|BackedEnum|null $navigationIcon = 'tabler-heartbeat';

    protected static ?string $recordTitleAttribute = 'title';

    public static function getNavigationLabel(): string
    {
        return 'Status Pages';
    }

    public static function getModelLabel(): string
    {
        return 'status page';
    }

    public static function getNavigationGroup(): ?string
    {
        return ServerResource::getNavigationGroup();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([PageForm::tabs()]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user')->withCount(['items as shown_count' => fn (Builder $items) => $items->where('shown', true)]))
            ->defaultSort(fn (Builder $query) => $query->orderByRaw('user_id is not null')->orderBy('title'))
            ->columns([
                TextColumn::make('title')->label('Page')->searchable()
                    ->description(fn (Page $page): string => $page->isMain() ? 'The panel\'s own page' : 'Of ' . ($page->user->username ?? 'a deleted user')),
                TextColumn::make('address')->label('Address')->state(fn (Page $page): string => $page->url())->copyable()->fontFamily('mono')
                    ->url(fn (Page $page): string => $page->url(), true),
                TextColumn::make('shown_count')->label('Rows shown'),
                TextColumn::make('lock')->label('Lock')->badge()
                    ->state(fn (Page $page): string => !Access::locked($page) ? 'Public' : ($page->pin ? 'PIN' : 'No PIN yet'))
                    ->color(fn (string $state): string => $state === 'No PIN yet' ? 'warning' : 'gray'),
                ToggleColumn::make('disabled')->label('Turned off')
                    ->disabled(fn (Page $page): bool => $page->isMain() || !user()?->can('update', $page))
                    ->beforeStateUpdated(fn (Page $page) => abort_if($page->isMain() || !user()?->can('update', $page), 403)),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getRelations(): array
    {
        return [ItemsRelationManager::class, PostsRelationManager::class];
    }

    public static function getPages(): array
    {
        return ['index' => ListStatusPages::route('/'), 'edit' => EditStatusPage::route('/{record}/edit')];
    }
}
