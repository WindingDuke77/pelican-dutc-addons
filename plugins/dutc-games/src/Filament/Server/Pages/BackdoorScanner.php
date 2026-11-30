<?php

namespace WindingDuke77\DutcGames\Filament\Server\Pages;

use App\Enums\SubuserPermission;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use RuntimeException;
use WindingDuke77\DutcGames\Jobs\ScanServer;
use WindingDuke77\DutcGames\Models\Run;

/** Garry's Mod: finds Lua that looks like a backdoor. Reads files only; fixing them is left to the owner. */
class BackdoorScanner extends GamePage
{
    protected static string $tool = 'backdoor_scanner';

    protected static ?string $slug = 'backdoor-scanner';

    protected static string|BackedEnum|null $navigationIcon = 'tabler-shield-search';

    protected static ?string $navigationLabel = 'Backdoor Scanner';

    protected static function viewPermission(): SubuserPermission
    {
        return SubuserPermission::FileReadContent;
    }

    public function getTitle(): string
    {
        return 'Backdoor Scanner';
    }

    private function run(): ?Run
    {
        return Run::for($this->server()->id, 'scan');
    }

    public function polling(): bool
    {
        return (bool) $this->run()?->isRunning();
    }

    public function getSubheading(): string
    {
        $intro = 'Looks through the Lua files in addons, lua, gamemodes and downloaded Workshop packs for code that lets someone else take over the server. Nothing is changed. A finding is a place to look, not proof: some admin tools do these things on purpose.';
        $run = $this->run();

        if (!$run) {
            return "$intro No scan yet.";
        }
        if ($run->isRunning()) {
            return "$intro Scanning, started {$run->started_at->diffForHumans()}. This page updates when it is done.";
        }

        $data = (array) $run->data;
        $when = $run->finished_at?->diffForHumans() ?? 'a while ago';
        $text = $run->error ? "$intro The last scan failed ($when): {$run->error}" : "$intro Last scan $when: " . number_format((int) ($data['files'] ?? 0)) . ' files, ' . number_format((int) ($data['total'] ?? 0)) . ' findings.';

        foreach (['too_big' => 'too big to read', 'unreadable' => 'could not be read'] as $key => $words) {
            if ($count = (int) ($data[$key] ?? 0)) {
                $text .= " {$count} " . ($count === 1 ? 'file was' : 'files were') . " $words.";
            }
        }

        return $text . (($data['stopped_early'] ?? false) ? ' The scan stopped at the file limit, so some files were not checked.' : '');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('scan')
                ->label('Scan now')
                ->tooltip('Scan now')
                ->icon('tabler-shield-search')
                ->disabled(fn () => $this->polling())
                ->authorize(fn () => $this->can(SubuserPermission::FileReadContent))
                ->action(fn () => $this->attempt(function () {
                    if (!Run::start($this->server()->id, 'scan')) {
                        throw new RuntimeException('A scan is already running.');
                    }
                    ScanServer::dispatch($this->server()->id);

                    return 'Scan started';
                }, 'Could not start the scan')),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function (?string $search, int|string $page, int|string $recordsPerPage) {
                $rows = (array) ($this->run()?->data['findings'] ?? []);
                if (filled($search)) {
                    $rows = array_filter($rows, fn ($row) => str_contains(mb_strtolower($row['file'] . ' ' . $row['rule']), mb_strtolower($search)));
                }

                return static::page(array_values($rows), $page, $recordsPerPage);
            })
            ->searchable()
            ->columns([
                TextColumn::make('severity')
                    ->label('Risk')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => ucfirst($state))
                    ->color(fn (string $state) => match ($state) {
                        'high' => 'danger',
                        'medium' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('file')
                    ->label('File')
                    ->description(fn (array $record) => 'Line ' . $record['line'])
                    ->wrap(),
                TextColumn::make('rule')->label('What it does')->wrap(),
                TextColumn::make('code')->label('Code')->fontFamily('mono')->size('xs')->wrap(),
            ])
            ->emptyStateHeading(fn () => $this->run()?->data ? 'Nothing suspicious found' : 'No scan yet')
            ->emptyStateDescription(fn () => $this->run()?->data ? 'No Lua file matched a known backdoor pattern.' : 'Press Scan now to check this server\'s Lua files.')
            ->emptyStateIcon('tabler-shield-check');
    }
}
