<?php

namespace WindingDuke77\DutcFiles\Filament\Server\Pages;

use App\Enums\ServerResourceType as R;
use App\Enums\SubuserPermission;
use App\Enums\TablerIcon;
use App\Facades\Activity;
use App\Filament\Server\Resources\Files\Pages\ListFiles;
use App\Models\File;
use App\Models\Server;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Support\Enums\IconSize;
use Filament\Support\Enums\Size;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Support\Facades\FilamentView;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use WindingDuke77\DutcFiles\Filament\Server\Widgets\FolderTree;
use WindingDuke77\DutcFiles\Filament\Server\Widgets\QuickAccess;
use WindingDuke77\DutcFiles\Models\FavouriteFile;
use WindingDuke77\DutcFiles\Models\GitRepo;
use WindingDuke77\DutcFiles\Services\GitImporter;
use WindingDuke77\DutcFiles\Services\Trash;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Pelican's file manager with the old panel's extras: New / SFTP Details / Git / Trash toolbar,
 * a star per file feeding Quick Access, and deletes that go to a 7-day trash.
 * Everything else is Pelican's own page; this only adjusts the table it builds.
 */
class DutcListFiles extends ListFiles
{
    /** @var Collection<string, int>|null starred paths in this server, for the star column */
    private ?Collection $starred = null;

    /** This page stands in for Pelican's file list, so it answers to the same page name (and route). */
    protected static function resolveResourcePageName(): string
    {
        return 'index';
    }

    public function table(Table $table): Table
    {
        $table = parent::table($table);

        /** @var Server $server */
        $server = Filament::getTenant();

        // Each part can be turned off in Admin, Plugins, DUTC Files, Settings; then Pelican's own behaviour stays.
        if (config('dutc-files.quick_access')) {
            $this->addStarColumn($table, $server);
        }
        if (config('dutc-files.trash')) {
            $this->sendDeletesToTrash($table, $server);
        }
        $this->useFileToolbar($table, $server);

        // Row buttons: pen, bin, then the menu. Filament's menu icon is a small filled one whose dots blur at this
        // size, so it gets an outlined one the size of the pen and bin.
        [$menus, $buttons] = collect($table->getRecordActions())->partition(fn ($action) => $action instanceof ActionGroup);
        $menus->each(fn (ActionGroup $menu) => $menu->icon(TablerIcon::DotsVertical)->iconSize(IconSize::ExtraLarge)->size(Size::Small));
        $table->recordActions([...$buttons->values(), ...$menus->values()]);

        return $table;
    }

    protected function getHeaderWidgets(): array
    {
        return array_values(array_filter([
            ...parent::getHeaderWidgets(),
            config('dutc-files.folder_tree') ? FolderTree::class : null,
            config('dutc-files.quick_access') ? QuickAccess::class : null,
        ]));
    }

    private function addStarColumn(Table $table, Server $server): void
    {
        $table->columns([
            'dutc_star' => IconColumn::make('dutc_star')
                ->label('')
                ->state(fn (File $file): bool => $this->starredPaths($server)->has(join_paths($this->path, $file->name)))
                ->icon(fn (bool $state) => $state ? TablerIcon::StarFilled : TablerIcon::Star)
                ->color(fn (bool $state) => $state ? 'warning' : 'gray')
                ->tooltip(fn (bool $state) => $state ? 'Remove from Quick Access' : 'Add to Quick Access')
                ->action(fn (File $file) => $this->toggleStar($server, $file)),
            ...$table->getColumns(),
        ]);
    }

    /** @return Collection<string, int> */
    private function starredPaths(Server $server): Collection
    {
        return $this->starred ??= FavouriteFile::query()
            ->where('user_id', user()?->id)
            ->where('server_id', $server->id)
            ->pluck('id', 'path');
    }

    private function toggleStar(Server $server, File $file): void
    {
        abort_unless(user()?->can(SubuserPermission::FileRead, $server), 403);

        $path = join_paths($this->path, $file->name);

        // The path column holds 700 characters; MySQL would refuse a longer one.
        if (mb_strlen($path) > 700) {
            Notification::make()->title('That path is too long to star')->body('Quick Access keeps paths up to 700 characters.')->warning()->send();

            return;
        }

        $deleted = FavouriteFile::query()->where('user_id', user()->id)->where('server_id', $server->id)->where('path', $path)->delete();

        if (!$deleted) {
            FavouriteFile::query()->create([
                'user_id' => user()->id,
                'server_id' => $server->id,
                'path' => $path,
                'is_directory' => (bool) $file->is_directory,
            ]);
        }

        $this->starred = null;
        $this->dispatch('dutc-favourite-files-changed');
    }

    private function sendDeletesToTrash(Table $table, Server $server): void
    {
        $full = fn (): bool => $this->diskNearlyFull($server);
        $description = fn (): string => $full()
            ? 'This server has used most of its disk space, so this is deleted for good to free space instead of going to the trash. This cannot be undone.'
            : 'It stays in the trash for ' . Trash::days() . ' days, so you can restore it. After that it is deleted for good. Delete for good skips the trash and cannot be undone.';
        // The plain submit always means Move to trash; deleting for good happens only from the button that says so and
        // sends forGood. When the disk is nearly full that button is the only one, and full tells trash() why.
        $submit = fn (): ?bool => $full() ? false : null;
        $forGood = fn (Action $action): array => [
            $action->makeModalSubmitAction('dutcDeleteForGood', arguments: ['forGood' => true, 'full' => $full()])->label('Delete for good')->color('danger'),
        ];

        $table->getAction('delete')
            ?->modalHeading(fn (File $file) => $full() ? "Delete {$file->name} for good?" : "Move {$file->name} to the trash?")
            ->modalDescription($description)
            ->modalSubmitActionLabel('Move to trash')
            ->modalSubmitAction($submit)
            ->extraModalFooterActions($forGood)
            ->successNotification(null)
            ->action(fn (File $file, array $arguments) => $this->trash($server, [$file], $arguments));

        $table->getBulkAction('fm_delete')
            ?->modalHeading(fn () => $full() ? 'Delete the selected files for good?' : 'Move the selected files to the trash?')
            ->modalDescription($description)
            ->modalSubmitActionLabel('Move to trash')
            ->modalSubmitAction($submit)
            ->extraModalFooterActions($forGood)
            ->successNotification(null)
            ->action(fn (Collection $files, array $arguments) => $this->trash($server, $files->all(), $arguments));

        // Pelican lists everything Wings returns; the trash folder is dropped here (not only hidden with CSS),
        // so browsers without :has() cannot see it or delete it for good by mistake.
        $table->modifyQueryUsing(fn ($query) => trim($this->path, '/') === '' ? $query->where('name', '!=', Trash::ROOT) : $query);
    }

    /**
     * 90% or more of a set disk limit used. Deleting then skips the trash, because the trash stays on the server's
     * disk for days and would not free the space the user is deleting to get back.
     */
    private function diskNearlyFull(Server $server): bool
    {
        $limit = R::DiskLimit->getResourceAmount($server);

        return $limit > 0 && R::Disk->getResourceAmount($server) >= $limit * 0.9;
    }

    /**
     * @param  array<File>  $files
     * @param  array{forGood?: bool, full?: bool}  $arguments  from the dialog button that was pressed
     */
    private function trash(Server $server, array $files, array $arguments = []): void
    {
        abort_unless(user()?->can(SubuserPermission::FileDelete, $server), 403);

        $forGood = (bool) ($arguments['forGood'] ?? false);

        // The dialog said Move to trash; deleting for good because the disk filled up since would be a nasty surprise.
        if (!$forGood && $this->diskNearlyFull($server)) {
            Notification::make()
                ->title('Nothing was deleted')
                ->body('The server ran low on disk space while the box was open, so the trash is skipped now. Delete again and the box offers Delete for good.')
                ->warning()
                ->send();

            return;
        }

        $this->deselectAllTableRecords();

        // One batch: all of it goes, or the message says what happened.
        $names = array_map(fn (File $file) => $file->name, $files);
        $trash = app(Trash::class);
        $moved = 0;
        try {
            if ($forGood) {
                $trash->deleteForGood($server, $this->path, $names);
            } else {
                $moved = $trash->moveToTrash($server, $this->path, $files, user());
            }
        } catch (Throwable $exception) {
            report($exception);
            Notification::make()->title($forGood ? 'Could not delete that' : 'Could not move that to the trash')->body($exception->getMessage())->danger()->send();
            $this->reloadFolder();

            return;
        }

        Activity::event('server:file.delete')
            ->property('directory', $this->path)
            ->property('files', $names)
            ->property('trash', !$forGood)
            ->log();

        // Stars and saved Git sources for what was deleted (and anything inside it) go too. Matched in PHP because
        // LIKE escaping differs between databases (SQLite has no default escape character).
        $paths = array_map(fn (string $name) => join_paths($this->path, $name), $names);
        $inside = fn ($row): bool => collect($paths)->contains(fn (string $path) => $row->path === $path || str_starts_with($row->path, $path . '/'));
        foreach ([FavouriteFile::class, GitRepo::class] as $model) {
            $model::query()->where('server_id', $server->id)->get()->filter($inside)->each->delete();
        }

        $this->dispatch('dutc-favourite-files-changed');

        Notification::make()
            ->title($moved === 1 ? "Moved {$names[0]} to the trash" : ($moved ? "Moved {$moved} items to the trash" : 'Deleted for good'))
            ->body(!empty($arguments['full']) ? 'The server is nearly out of disk space, so the trash was skipped.' : null)
            ->success()
            ->send();

        $this->reloadFolder();
    }

    private function useFileToolbar(Table $table, Server $server): void
    {
        // Pelican puts its file buttons in the table toolbar, after the bulk actions group.
        $toolbar = collect($table->getToolbarActions());
        $bulk = $toolbar->reject(fn ($action) => $action instanceof Action)->values()->all();
        $actions = $toolbar
            ->filter(fn ($action) => $action instanceof Action)
            ->keyBy(fn (Action $action) => $action->getName());

        // Short English labels; other languages keep Pelican's translated tooltip as the label.
        $labelled = fn (string $name, string $label): ?Action => ($action = $actions->get($name))
            ?->label(app()->isLocale('en') ? $label : ($action->getTooltip() ?? $label))->hiddenLabel(false)->tooltip(null);

        $uploadFolder = Action::make('dutc_upload_folder')
            ->label('Upload folder')
            ->icon(TablerIcon::FolderUp)
            ->authorize(fn () => (bool) user()?->can(SubuserPermission::FileCreate, $server))
            ->alpineClickHandler("document.getElementById('dutc-folder-input')?.click()");

        // grouped(): with Pelican's icon button style on, every action is made an icon button, and inside a menu
        // that shows only the icon. Menu rows keep their names whatever the style.
        $new = ActionGroup::make(array_map(fn (Action $action) => $action->grouped(), array_values(array_filter([
            $labelled('new_file', 'New File'),
            $labelled('new_folder', 'New Folder'),
            config('dutc-files.upload_folder') ? $uploadFolder : null,
            $labelled('uploadURL', 'Download from URL'),
        ]))))->label('New')->icon(TablerIcon::Plus)->button()->color('gray');

        // Show or hide dot files, remembered in this browser; dutc-files' style hook does the hiding.
        $hidden = Action::make('dutc_hidden')
            ->label('Hidden files')
            ->icon(TablerIcon::EyeOff)
            ->button()
            ->color('gray')
            ->alpineClickHandler(<<<'JS'
                document.documentElement.classList.toggle('dutc-hide-dotfiles');
                try { localStorage.setItem('dutc-hide-dotfiles', document.documentElement.classList.contains('dutc-hide-dotfiles') ? '1' : ''); } catch (e) {}
                JS);

        $table->toolbarActions(array_values(array_filter([
            ...$bulk,
            config('dutc-files.hidden_files') ? $hidden : null,
            $new,
            $actions->get('uploadFile'),
            config('dutc-files.sftp_details') ? $this->sftpDetailsAction($server) : null,
            config('dutc-files.git') ? $this->gitActions($server) : null,
            // With the trash off, the button stays while it still holds files, so they can be restored.
            config('dutc-files.trash') || app(Trash::class)->summary($server)[0] > 0 ? $this->trashAction($server) : null,
            config('dutc-files.text_search') ? Action::make('dutc_search_text')
                ->label('Search text')
                ->icon(TablerIcon::FileSearch)
                ->button()
                ->color('gray')
                ->tooltip('Find text inside the files in this folder and the folders below it')
                ->authorize(fn () => (bool) user()?->can(SubuserPermission::FileRead, $server))
                ->url(SearchText::getUrl(['path' => $this->path], tenant: $server)) : null,
            config('dutc-files.disk_use') ? Action::make('dutc_disk_use')
                ->label('Disk use')
                ->icon(TablerIcon::ChartPie)
                ->button()
                ->color('gray')
                ->tooltip('See the biggest folders and files in this folder and the folders below it')
                ->authorize(fn () => (bool) user()?->can(SubuserPermission::FileRead, $server))
                ->url(DiskUsePage::getUrl(['path' => $this->path], tenant: $server)) : null,
            $actions->get('search'),
        ])));
    }

    private function sftpDetailsAction(Server $server): Action
    {
        // An empty alias must fall back to the node address too (Pelican's own link only handles null).
        $address = ($server->node->daemon_sftp_alias ?: $server->node->fqdn) . ':' . $server->node->daemon_sftp;
        $username = user()?->username . '.' . $server->uuid_short;
        $launch = 'sftp://' . rawurlencode($username) . '@' . $address . '/' . ltrim($this->path, '/');

        return Action::make('dutc_sftp')
            ->label('SFTP Details')
            ->icon(TablerIcon::Plug)
            ->button()
            ->color('gray')
            ->authorize(fn () => (bool) user()?->can(SubuserPermission::FileSftp, $server))
            ->modalHeading('Connect with an app')
            ->modalDescription('Use these details in an SFTP app, for example WinSCP or FileZilla. Use SFTP, not FTP or FTPS.')
            ->modalWidth('md')
            ->schema([
                TextEntry::make('dutc_sftp_host')->label('Host')->state('sftp://' . $address)->copyable(),
                TextEntry::make('dutc_sftp_username')->label('Username')->state($username)->copyable(),
                TextEntry::make('dutc_sftp_password')->label('Password')->state('The same password you use to sign in here. SSH keys added to your account work too.'),
            ])
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close')
            ->extraModalFooterActions([
                Action::make('dutc_sftp_launch')
                    ->label('Launch SFTP')
                    ->button()
                    ->color('primary')
                    ->url($launch),
            ]);
    }

    private function gitActions(Server $server): ActionGroup
    {
        $canWrite = fn (): bool => (bool) user()?->can(SubuserPermission::FileCreate, $server);
        // Pull moves the old folder to the trash, so it also needs delete permission.
        $canPull = fn (): bool => $canWrite() && (bool) user()?->can(SubuserPermission::FileDelete, $server);
        $repo = GitRepo::query()->where('server_id', $server->id)->where('path', $this->path)->first();

        return ActionGroup::make([
            Action::make('dutc_git_clone')
                ->label('Clone')
                ->icon(TablerIcon::BrandGit)
                ->authorize($canWrite)
                ->modalHeading('Clone a repository')
                ->modalDescription('Downloads the latest copy of a public GitHub, GitLab or Codeberg repository into this folder. No history and no submodules.')
                ->schema([
                    TextInput::make('url')->label('Repository address')->placeholder('https://github.com/owner/repository')->required()->url()->maxLength(512),
                    TextInput::make('branch')->label('Branch')->default('main')->required()->maxLength(255),
                    TextInput::make('folder')->label('Folder name')->helperText('Leave empty to use the repository name.')->maxLength(255),
                ])
                ->modalSubmitActionLabel('Clone')
                ->grouped() // a menu row with its name, whatever the button style (see the New menu)
                ->action(function (array $data) use ($server) {
                    $this->runGit(fn () => app(GitImporter::class)->clone($server, $this->path, $data['url'], $data['branch'], $data['folder'] ?? null), 'Cloned ' . $data['url']);
                }),
            Action::make('dutc_git_pull')
                ->label('Pull')
                ->icon(TablerIcon::GitPullRequest)
                ->authorize($canPull)
                ->disabled(!$repo)
                ->tooltip($repo ? null : 'Open a folder that was cloned here first.')
                ->requiresConfirmation()
                ->modalHeading('Pull the latest copy?')
                ->modalDescription($repo ? "Downloads the latest {$repo->branch} of {$repo->url}. This folder goes to the trash first, so local changes can be restored for " . Trash::days() . ' days.' : null)
                ->grouped()
                ->action(function () use ($server, $repo) {
                    $this->runGit(fn () => app(GitImporter::class)->pull($server, $repo, user()), 'Pulled the latest ' . $repo?->branch);
                }),
        ])->label('Git')->icon(TablerIcon::BrandGit)->button()->color('gray');
    }

    private function runGit(callable $work, string $done): void
    {
        try {
            $work();
        } catch (Throwable $exception) {
            // Wrong address, branch or a name clash is the user's to fix, not an error for the log.
            if (!$exception instanceof RuntimeException && !$exception instanceof InvalidArgumentException) {
                report($exception);
            }

            Notification::make()->title('Git did not finish')->body($exception->getMessage())->danger()->send();
            $this->reloadFolder();

            return;
        }

        Activity::event('server:file.pull')->property('directory', $this->path)->property('git', $done)->log();
        Notification::make()->title($done)->success()->send();
        $this->reloadFolder();
    }

    private function trashAction(Server $server): Action
    {
        [$count, $bytes] = app(Trash::class)->summary($server);

        return Action::make('dutc_trash')
            ->label('Trash' . ($count ? "  {$count}" : '') . ($bytes ? ' · ' . convert_bytes_to_readable($bytes, 1) : ''))
            ->icon(TablerIcon::Trash)
            ->button()
            // The trash counts towards the disk limit; point at it when space is short.
            ->color($count && $this->diskNearlyFull($server) ? 'warning' : 'gray')
            ->tooltip($count && $this->diskNearlyFull($server) ? 'The trash uses this server\'s disk space. Empty it to free space.' : null)
            ->authorize(fn () => (bool) user()?->can(SubuserPermission::FileRead, $server))
            ->url(TrashPage::getUrl(tenant: $server));
    }

    private function reloadFolder(): void
    {
        $url = ListFiles::getUrl(['path' => $this->path]);
        $this->redirect($url, FilamentView::hasSpaMode($url));
    }
}
