<?php

namespace WindingDuke77\DutcFiles\Filament\Server\Pages;

use App\Enums\SubuserPermission;
use App\Enums\TablerIcon;
use App\Facades\Activity;
use App\Filament\Server\Resources\Files\Pages\ListFiles;
use App\Models\Server;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use WindingDuke77\DutcFiles\Models\TrashItem;
use WindingDuke77\DutcFiles\Services\Trash;
use RuntimeException;
use Throwable;

/** What the file manager deleted in the last few days (DUTC Files settings), with Restore and Delete for good. */
class TrashPage extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'trash';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'dutc-files::trash-page';

    public function getTitle(): string
    {
        return 'Trash';
    }

    public function getSubheading(): ?string
    {
        [$count, $bytes] = app(Trash::class)->summary($this->server());

        // The hourly clean-up runs from the panel's scheduler; items well past their time mean cron is not running it.
        $stale = TrashItem::query()->where('server_id', $this->server()->id)->where('expires_at', '<', now()->subHours(2))->exists();

        return 'Files you delete in the file manager wait here for ' . Trash::days() . " days, then they are deleted for good. Files deleted over SFTP do not come here. {$count} " . ($count === 1 ? 'item' : 'items') . ($bytes ? ', ' . convert_bytes_to_readable($bytes, 1) . ' of files' : '') . '.'
            . ($stale ? ' Some items are past ' . Trash::days() . ' days and still here: the panel\'s scheduler (cron running "php artisan schedule:run") is not running, so ask the admin to check it.' : '');
    }

    public static function canAccess(): bool
    {
        $server = Filament::getTenant();

        return $server instanceof Server && (bool) user()?->can(SubuserPermission::FileRead, $server);
    }

    public function table(Table $table): Table
    {
        $server = $this->server();
        $can = fn (SubuserPermission $permission): bool => (bool) user()?->can($permission, $server);

        return $table
            ->query(TrashItem::query()->where('server_id', $server->id))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label('Name')
                    ->icon(fn (TrashItem $item) => $item->is_directory ? TablerIcon::Folder : TablerIcon::File)
                    ->searchable(),
                TextColumn::make('original_path')
                    ->label('Was in')
                    ->formatStateUsing(fn (string $state) => dirname($state)),
                TextColumn::make('size')
                    ->label('Size')
                    ->formatStateUsing(fn (int $state, TrashItem $item) => $item->is_directory ? 'Folder' : convert_bytes_to_readable($state, 1)),
                TextColumn::make('created_at')->label('Deleted')->since(),
                TextColumn::make('expires_at')->label('Gone for good')->dateTime('j M, H:i'),
            ])
            ->recordActions([
                Action::make('restore')
                    ->label('Restore')
                    ->icon(TablerIcon::Restore)
                    ->authorize(fn () => $can(SubuserPermission::FileCreate))
                    ->action(function (TrashItem $item) {
                        $this->attempt(fn () => app(Trash::class)->restore($item), "Restored {$item->name}", 'server:file.restore', $item->original_path);
                    }),
                Action::make('destroy')
                    ->label('Delete for good')
                    ->icon(TablerIcon::TrashX)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(fn (TrashItem $item) => "Delete {$item->name} for good?")
                    ->modalDescription('This cannot be undone.')
                    ->authorize(fn () => $can(SubuserPermission::FileDelete))
                    ->action(function (TrashItem $item) {
                        $this->attempt(fn () => app(Trash::class)->destroy($item), "Deleted {$item->name} for good", 'server:file.delete', $item->original_path);
                    }),
            ])
            ->headerActions([
                Action::make('files')
                    ->label('Back to files')
                    ->icon(TablerIcon::ArrowBackUp)
                    ->button()
                    ->color('gray')
                    ->url(ListFiles::getUrl(tenant: $server)),
                Action::make('empty')
                    ->label('Empty trash')
                    ->icon(TablerIcon::TrashX)
                    ->button()
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Empty the trash?')
                    ->modalDescription('Everything in the trash is deleted for good. This cannot be undone.')
                    ->authorize(fn () => $can(SubuserPermission::FileDelete))
                    ->action(function () use ($server) {
                        $this->attempt(fn () => app(Trash::class)->empty($server), 'Emptied the trash', 'server:file.delete', '/' . Trash::ROOT);
                    }),
            ])
            ->emptyStateHeading('The trash is empty')
            ->emptyStateDescription('Files you delete in the file manager will wait here for ' . Trash::days() . ' days.')
            ->emptyStateIcon(TablerIcon::Trash);
    }

    private function attempt(callable $work, string $done, string $event, string $path): void
    {
        try {
            $work();
        } catch (Throwable $exception) {
            // A name clash is the user's to fix, not an error for the log.
            if (!$exception instanceof RuntimeException) {
                report($exception);
            }

            Notification::make()->title('That did not work')->body($exception->getMessage())->danger()->send();

            return;
        }

        Activity::event($event)->property('files', $path)->property('trash', true)->log();
        Notification::make()->title($done)->success()->send();
    }

    private function server(): Server
    {
        /** @var Server $server */
        $server = Filament::getTenant();

        return $server;
    }
}
