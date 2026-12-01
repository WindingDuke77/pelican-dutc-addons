<?php

namespace WindingDuke77\DutcServers\Filament\Server\Pages;

use App\Enums\BackupStatus;
use App\Enums\SubuserPermission;
use App\Enums\TablerIcon;
use App\Facades\Activity;
use App\Filament\Server\Resources\Backups\BackupResource;
use App\Models\Backup;
use App\Models\Server;
use App\Repositories\Daemon\DaemonFileRepository;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Url;
use Throwable;
use WindingDuke77\DutcServers\Backups\BackupFiles;
use WindingDuke77\DutcServers\Jobs\RestoreFromBackup;

/** Backup Explorer: the folders and files in a backup, each of which can be restored into the live server files. */
class BackupExplorer extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'backup-explorer';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'dutc-servers::table-page';

    #[Url]
    public ?int $backup = null;

    #[Url]
    public string $path = '';

    /** This request's copy of the listing (false: not fetched yet). */
    private array|string|null|false $tree = false;

    public static function canAccess(): bool
    {
        $server = Filament::getTenant();

        return config('dutc-servers.backup_explorer') && $server instanceof Server
            && user()?->can(SubuserPermission::BackupRead, $server) && user()?->can(SubuserPermission::FileRead, $server);
    }

    /** "Explore" on each finished backup in Pelican's backup list. */
    public static function exploreAction(): Action
    {
        return Action::make('dutc_explore')
            ->label('Explore')
            ->tooltip(fn (Backup $backup) => BackupFiles::supports($backup) ? 'Explore the files in this backup' : 'Backups kept in this storage cannot be explored')
            ->icon(TablerIcon::FolderSearch)
            ->authorize(fn () => static::canAccess())
            ->visible(fn (Backup $backup) => $backup->status === BackupStatus::Successful)
            ->disabled(fn (Backup $backup) => !BackupFiles::supports($backup))
            ->url(fn (Backup $backup) => BackupFiles::supports($backup) ? static::getUrl(['backup' => $backup->id]) : null);
    }

    public function mount(): void
    {
        abort_unless(BackupFiles::supports($this->record()), 404);
    }

    public function getTitle(): string
    {
        return 'Backup ' . $this->record()->name;
    }

    public function getSubheading(): string
    {
        $backup = $this->record();

        return 'Made ' . $backup->created_at?->format('j M Y, H:i') . ', ' . convert_bytes_to_readable($backup->bytes, 1) . ' packed. '
            . 'Restore copies a file or folder from the backup into the live server files.';
    }

    public function getBreadcrumbs(): array
    {
        $crumbs = [BackupResource::getUrl() => 'Backups', static::getUrl(['backup' => $this->backup]) => $this->record()->name];
        $at = '';
        foreach (array_filter(explode('/', $this->folder())) as $segment) {
            $at = ltrim("$at/$segment", '/');
            $crumbs[static::getUrl(['backup' => $this->backup, 'path' => $at])] = $segment;
        }

        return $crumbs;
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function (int $page, int|string $recordsPerPage) {
                $tree = $this->tree();
                $rows = [];
                foreach (is_array($tree) ? $tree[$this->folder()] ?? [] : [] as $name => [$isFolder, $size, $modified]) {
                    $rows[(string) $name] = ['name' => (string) $name, 'folder' => $isFolder, 'size' => $size, 'modified' => $modified ? CarbonImmutable::createFromTimestamp($modified) : null];
                }
                // Folders first, then by name as people sort them (2 before 10).
                uasort($rows, fn (array $a, array $b) => $b['folder'] <=> $a['folder'] ?: strnatcasecmp($a['name'], $b['name']));
                $perPage = (int) $recordsPerPage;

                return new LengthAwarePaginator(array_slice($rows, ($page - 1) * $perPage, $perPage, true), count($rows), $perPage, $page);
            })
            ->paginated([25, 50, 100])
            ->defaultPaginationPageOption(50)
            ->poll(fn () => $this->tree() === null ? '3s' : null)
            ->columns([
                TextColumn::make('name')->label('Name')
                    ->icon(fn (array $record) => $record['folder'] ? TablerIcon::Folder : TablerIcon::File)
                    ->url(fn (array $record) => $record['folder'] ? static::getUrl(['backup' => $this->backup, 'path' => BackupFiles::clean("{$this->folder()}/{$record['name']}")]) : null),
                TextColumn::make('size')->label('Size')->formatStateUsing(fn ($state) => convert_bytes_to_readable((int) $state, 1)),
                TextColumn::make('modified')->label('Modified')->dateTime('j M Y, H:i')->placeholder('--'),
            ])
            ->recordActions([
                Action::make('restore')
                    ->label('Restore')
                    ->tooltip('Restore into the server files')
                    ->icon(TablerIcon::Restore)
                    ->authorize(fn () => (bool) user()?->can(SubuserPermission::BackupRestore, $this->server()))
                    ->modalHeading(fn (array $record) => "Restore {$record['name']}")
                    ->modalDescription(fn (array $record) => ($record['folder'] ? 'The folder and everything in it is' : 'The file is') . ' copied from the backup into the live server files. You get a notification when it is done.')
                    ->schema([
                        Radio::make('where')->label('Restore to')->required()->default('original')->live()
                            ->options(['original' => 'Where it was: /' . $this->folder(), 'other' => 'Another folder']),
                        TextInput::make('folder')->label('Folder')->placeholder('For example restored/world')->maxLength(512)
                            ->helperText('A folder in the server files. It is made if it does not exist.')
                            ->visible(fn (Get $get) => $get('where') === 'other')
                            ->required(fn (Get $get) => $get('where') === 'other'),
                        Checkbox::make('replace')->label('Replace it if something with the same name is already there')
                            ->helperText('Without this, nothing that is already there is touched.'),
                    ])
                    ->modalSubmitActionLabel('Restore')
                    ->action(fn (array $record, array $data, Action $action) => $this->restore($record, $data, $action)),
            ])
            ->emptyStateIcon(TablerIcon::FolderSearch)
            ->emptyStateHeading(fn () => match (true) {
                $this->tree() === null => 'Reading the backup',
                is_string($this->tree()) => 'This backup could not be read',
                default => 'This folder is empty',
            })
            ->emptyStateDescription(fn () => match (true) {
                $this->tree() === null => 'Big backups can take a few minutes. This page updates by itself.',
                is_string($this->tree()) => $this->tree() . ' Reload the page in a minute to try again.',
                default => null,
            });
    }

    /** @param array{name: string, folder: bool} $record */
    private function restore(array $record, array $data, Action $action): void
    {
        $backup = $this->record();
        $source = BackupFiles::clean("{$this->folder()}/{$record['name']}");
        $folder = BackupFiles::clean(($data['where'] ?? '') === 'other' ? (string) ($data['folder'] ?? '') : $this->folder());

        if (!$source || $folder === null) {
            Notification::make()->title('That folder name is not allowed')->body('Use a folder inside the server files, without "..".')->danger()->send();
            $action->halt();
        }

        $replace = (bool) ($data['replace'] ?? false);

        // Never overwrite without asking. The restore checks again before it moves anything into place.
        try {
            $taken = !$replace && BackupFiles::exists((new DaemonFileRepository())->setServer($this->server()), $folder, $record['name']);
        } catch (Throwable $exception) {
            report($exception);
            Notification::make()->title('Could not check the server files')->body('The node did not answer. Try again in a moment.')->danger()->send();
            $action->halt();
        }

        if ($taken) {
            Notification::make()->title("{$record['name']} is already in /$folder")->body('Tick "Replace" to overwrite it, or pick another folder.')->warning()->send();
            $action->halt();
        }

        RestoreFromBackup::dispatch($backup->id, user()->id, $source, $folder, $replace);
        Activity::event('server:backup.explore-restore')->subject($backup)->property(['name' => $backup->name, 'path' => "/$source", 'to' => "/$folder"])->log();
        Notification::make()->title("Restoring {$record['name']}")->body('You get a notification when it is done. Big backups can take a few minutes.')->success()->send();
    }

    private function tree(): array|string|null
    {
        if ($this->tree === false) {
            $this->tree = BackupFiles::tree($this->record(), user());
        }

        return $this->tree;
    }

    private function folder(): string
    {
        return BackupFiles::clean($this->path) ?? '';
    }

    /** Only this server's finished backups; the id in the address is never trusted on its own. */
    private function record(): Backup
    {
        return $this->server()->backups()->with('backupHost')->whereKey($this->backup)->where('is_successful', true)->firstOrFail();
    }

    private function server(): Server
    {
        /** @var Server $server */
        $server = Filament::getTenant();

        return $server;
    }
}
