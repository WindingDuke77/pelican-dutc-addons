<?php

namespace WindingDuke77\DutcGames\Filament\Server\Pages;

use App\Enums\SubuserPermission;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use WindingDuke77\DutcGames\Services\BackupFirst;

/**
 * Installed and Browse tabs for a plugin or mod site. Rows are arrays built by the page from Wings and the
 * site (never from the browser): name, detail, url, version, latest, installed, update.
 */
abstract class ModManagerPage extends GamePage
{
    protected bool $siteDown = false;

    protected bool $nodeDown = false;

    /** installedRows() of this request, null when the node did not answer; the table, its actions and Update all share it. */
    private ?array $installed = null;

    private bool $loaded = false;

    abstract protected function browseLabel(): string;

    /** @return array<string, array<string, mixed>> */
    abstract protected function installedRows(): array;

    abstract protected function browseRows(string $search, int $page): LengthAwarePaginator;

    /** @param array<string, mixed> $row */
    abstract protected function installRow(array $row): string;

    /** @param array<string, mixed> $row */
    abstract protected function removeRow(array $row): string;

    public function tabs(): array
    {
        return ['installed' => 'Installed', 'browse' => $this->browseLabel()];
    }

    public function table(Table $table): Table
    {
        $browsing = fn () => $this->tab === 'browse';

        return $table
            ->records(function (?string $search, int|string $page, int|string $recordsPerPage) use ($browsing) {
                if ($browsing()) {
                    try {
                        return $this->browseRows(trim((string) $search), max(1, (int) $page));
                    } catch (Throwable $exception) {
                        report($exception);
                        $this->siteDown = true;

                        return new LengthAwarePaginator([], 0, 10, 1);
                    }
                }

                $rows = $this->installed();
                if ($rows === null) {
                    return new LengthAwarePaginator([], 0, 10, 1);
                }
                if (filled($search)) {
                    $rows = array_filter($rows, fn ($row) => str_contains(mb_strtolower($row['name'] . ' ' . $row['detail']), mb_strtolower($search)));
                }

                return static::page($rows, $page, $recordsPerPage);
            })
            ->searchable()
            // The sites send 10 a page, so both tabs use 10.
            ->paginated([10])
            ->searchPlaceholder(fn () => $browsing() ? 'Search ' . str_replace('Browse ', '', $this->browseLabel()) : 'Search installed')
            ->columns([
                TextColumn::make('name')->label('Name')->wrap()
                    ->description(fn (array $record) => $record['detail'] ?: null)
                    ->url(fn (array $record) => $record['url'] ?: null, true),
                TextColumn::make('version')->label('Installed')->placeholder('Unknown')->hidden($browsing),
                TextColumn::make('latest')->label('Latest')->placeholder('Not on the site')->badge()
                    ->color(fn (array $record) => $record['update'] ? 'warning' : 'gray')
                    ->description(fn (array $record) => $record['update'] ? 'Update available' : null),
            ])
            ->headerActions([
                Action::make('updateAll')
                    ->label('Update all')
                    ->icon('tabler-arrow-big-up-lines')
                    ->visible(fn () => !$browsing() && $this->outdated())
                    ->authorize(fn () => $this->can(SubuserPermission::FileCreate, SubuserPermission::FileUpdate))
                    ->requiresConfirmation()
                    ->modalHeading('Update all?')
                    ->modalDescription(fn () => 'Updates ' . implode(', ', array_column($this->outdated(), 'name')) . ', one after another.')
                    ->schema(fn () => BackupFirst::fields($this->server()))
                    ->action(fn (array $data) => $this->updateAll(!empty($data['backup_first']))),
            ])
            ->recordActions([
                Action::make('install')
                    ->label('Install')
                    ->icon('tabler-download')
                    ->visible(fn (array $record) => !$record['installed'])
                    ->authorize(fn () => $this->can(SubuserPermission::FileCreate))
                    ->modalHidden(fn () => !BackupFirst::offered($this->server()))
                    ->modalHeading(fn (array $record) => "Install {$record['name']}?")
                    ->modalSubmitActionLabel('Install')
                    ->schema(fn () => BackupFirst::fields($this->server()))
                    ->action(fn (array $record, array $data) => $this->attempt(fn () => $this->backupThen($data, "Before mod install: {$record['name']}", fn () => $this->installRow($record)), "Could not install {$record['name']}")),
                Action::make('update')
                    ->label('Update')
                    ->icon('tabler-arrow-big-up-lines')
                    ->visible(fn (array $record) => $record['installed'] && $record['update'])
                    ->authorize(fn () => $this->can(SubuserPermission::FileCreate, SubuserPermission::FileUpdate))
                    ->modalHidden(fn () => !BackupFirst::offered($this->server()))
                    ->modalHeading(fn (array $record) => "Update {$record['name']}?")
                    ->modalSubmitActionLabel('Update')
                    ->schema(fn () => BackupFirst::fields($this->server()))
                    ->action(fn (array $record, array $data) => $this->attempt(fn () => $this->backupThen($data, "Before mod update: {$record['name']}", fn () => $this->installRow($record)), "Could not update {$record['name']}")),
                Action::make('remove')
                    ->label('Remove')
                    ->icon('tabler-trash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(fn (array $record) => "Remove {$record['name']}?")
                    ->modalDescription('The file is deleted from the server. Its settings and data files stay.')
                    ->visible(fn (array $record) => $record['installed'] && !$browsing())
                    ->authorize(fn () => $this->can(SubuserPermission::FileDelete))
                    ->action(fn (array $record) => $this->attempt(fn () => $this->removeRow($record), "Could not remove {$record['name']}")),
            ])
            ->emptyStateHeading(fn () => $browsing() ? ($this->siteDown ? 'The site did not answer' : 'Nothing found') : ($this->nodeDown ? 'The node did not answer' : 'Nothing installed yet'))
            ->emptyStateDescription(fn () => $browsing() ? ($this->siteDown ? 'Try again in a minute.' : 'Try other words.') : ($this->nodeDown ? 'Try again in a minute.' : 'Find something to install in ' . $this->browseLabel() . '.'))
            ->emptyStateIcon('tabler-puzzle');
    }

    /** @return array<string, array<string, mixed>>|null */
    private function installed(): ?array
    {
        if (!$this->loaded) {
            $this->loaded = true;
            try {
                $this->installed = $this->installedRows();
            } catch (Throwable $exception) {
                // The node is down or not answering: say so instead of an error page.
                report($exception);
                $this->nodeDown = true;
                $this->installed = null;
            }
        }

        return $this->installed;
    }

    /** @return array<string, array<string, mixed>> */
    private function outdated(): array
    {
        return array_filter($this->installed() ?? [], fn (array $row) => $row['installed'] && $row['update']);
    }

    /** Each row on its own, so one failure does not stop the rest, then one notification. */
    private function updateAll(bool $backupFirst): void
    {
        if ($backupFirst) {
            try {
                BackupFirst::make($this->server(), 'Before mod update: ' . implode(', ', array_column($this->outdated(), 'name')));
            } catch (RuntimeException $exception) {
                Notification::make()->title('Nothing was updated')->body($exception->getMessage())->danger()->send();

                return;
            }
        }

        $updated = $failed = [];
        foreach ($this->outdated() as $row) {
            try {
                $this->installRow($row);
                $updated[] = $row['name'];
            } catch (InvalidArgumentException|RuntimeException $exception) {
                $failed[] = "{$row['name']} ({$exception->getMessage()})";
            } catch (Throwable $exception) {
                report($exception);
                $failed[] = "{$row['name']} (the node or the website did not answer)";
            }
        }
        $this->forget();

        Notification::make()
            ->title('Updated ' . count($updated) . ', ' . count($failed) . ' failed')
            ->body(implode(' ', array_filter([
                $updated ? 'Updated: ' . implode(', ', $updated) . '.' : null,
                $failed ? 'Failed: ' . implode(', ', $failed) . '.' : null,
            ])))
            ->status($failed ? ($updated ? 'warning' : 'danger') : 'success')
            ->send();
    }

    /** Starts the backup first when the user ticked it, then runs $work. A backup that does not start throws, so $work does not run. */
    private function backupThen(array $data, string $name, callable $work): mixed
    {
        if (!empty($data['backup_first']) && BackupFirst::offered($this->server())) {
            BackupFirst::make($this->server(), $name);
        }

        return $work();
    }

    /** After a change the table reads the server again. */
    private function forget(): void
    {
        $this->loaded = false;
        $this->installed = null;
        $this->nodeDown = false;
    }

    protected function attempt(callable $work, string $failed = 'That did not work'): void
    {
        parent::attempt($work, $failed);
        $this->forget();
    }
}
