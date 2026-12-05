<?php

namespace WindingDuke77\DutcStatus\Filament\App\Resources\StatusPages;

use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use WindingDuke77\DutcStatus\Access;
use WindingDuke77\DutcStatus\Filament\Admin\Resources\StatusPages\ItemsRelationManager;
use WindingDuke77\DutcStatus\Filament\Admin\Resources\StatusPages\PostsRelationManager;
use WindingDuke77\DutcStatus\Filament\App\Resources\StatusPages\Pages\EditStatusPage;
use WindingDuke77\DutcStatus\Filament\App\Resources\StatusPages\Pages\ListStatusPages;
use WindingDuke77\DutcStatus\Filament\PageForm;
use WindingDuke77\DutcStatus\Models\Page;

/** A person's own status pages, in their account. Only ever their own: see getEloquentQuery. */
class StatusPageResource extends Resource
{
    protected static ?string $model = Page::class;

    protected static ?string $slug = 'status-pages';

    protected static string|BackedEnum|null $navigationIcon = 'tabler-heartbeat';

    protected static ?string $recordTitleAttribute = 'title';

    public static function getNavigationLabel(): string
    {
        return 'Status pages';
    }

    public static function getModelLabel(): string
    {
        return 'status page';
    }

    public static function canViewAny(): bool
    {
        return Access::mayHave(user());
    }

    public static function canCreate(): bool
    {
        return Access::mayAdd(user());
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('user_id', user()?->id);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([PageForm::tabs()]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount(['items as shown_count' => fn (Builder $items) => $items->where('shown', true)]))
            ->defaultSort('title')
            ->paginated(false)
            ->emptyStateHeading('No status page yet')
            ->emptyStateDescription('Make one, then add your servers. Visitors see only the names you give them.')
            ->columns([
                TextColumn::make('title')->label('Page'),
                TextColumn::make('address')->label('Address')->state(fn (Page $page): string => $page->url())->copyable()->fontFamily('mono')
                    ->url(fn (Page $page): string => $page->url(), true),
                TextColumn::make('shown_count')->label('Servers shown'),
                TextColumn::make('lock')->label('Lock')->badge()
                    ->state(fn (Page $page): string => match (true) {
                        $page->disabled => 'Turned off by an admin',
                        !Access::locked($page) => 'Public',
                        default => $page->pin ? 'PIN' : 'No PIN yet',
                    })
                    ->color(fn (string $state): string => $state === 'PIN' || $state === 'Public' ? 'gray' : 'warning'),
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
