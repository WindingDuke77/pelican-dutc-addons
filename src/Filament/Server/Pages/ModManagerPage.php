<?php

namespace WindingDuke77\DutcGames\Filament\Server\Pages;

use App\Enums\SubuserPermission;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Throwable;

/**
 * Installed and Browse tabs for a plugin or mod site. Rows are arrays built by the page from Wings and the
 * site (never from the browser): name, detail, url, version, latest, installed, update.
 */
abstract class ModManagerPage extends GamePage
{
    protected bool $siteDown = false;

    protected bool $nodeDown = false;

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

                try {
                    $rows = $this->installedRows();
                } catch (Throwable $exception) {
                    // The node is down or not answering: say so instead of an error page.
                    report($exception);
                    $this->nodeDown = true;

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
            ->recordActions([
                Action::make('install')
                    ->label('Install')
                    ->icon('tabler-download')
                    ->visible(fn (array $record) => !$record['installed'])
                    ->authorize(fn () => $this->can(SubuserPermission::FileCreate))
                    ->action(fn (array $record) => $this->attempt(fn () => $this->installRow($record), "Could not install {$record['name']}")),
                Action::make('update')
                    ->label('Update')
                    ->icon('tabler-arrow-big-up-lines')
                    ->visible(fn (array $record) => $record['installed'] && $record['update'])
                    ->authorize(fn () => $this->can(SubuserPermission::FileCreate, SubuserPermission::FileUpdate))
                    ->action(fn (array $record) => $this->attempt(fn () => $this->installRow($record), "Could not update {$record['name']}")),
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
}
