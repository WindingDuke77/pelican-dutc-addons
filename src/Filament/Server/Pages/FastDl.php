<?php

namespace WindingDuke77\DutcGames\Filament\Server\Pages;

use App\Enums\SubuserPermission;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use RuntimeException;
use WindingDuke77\DutcGames\Jobs\SyncFastDl;
use WindingDuke77\DutcGames\Models\Run;

/** Source games: copies maps, materials, models and sounds to the panel's FastDL bucket, so players download them fast. */
class FastDl extends GamePage
{
    protected static string $tool = 'fastdl';

    protected static ?string $slug = 'fastdl';

    protected static string|BackedEnum|null $navigationIcon = 'tabler-cloud-upload';

    protected static ?string $navigationLabel = 'FastDL';

    public static function canAccess(): bool
    {
        return parent::canAccess() && SyncFastDl::configured();
    }

    protected static function viewPermission(): SubuserPermission
    {
        return SubuserPermission::FileReadContent;
    }

    public function getTitle(): string
    {
        return 'FastDL';
    }

    private function run(): ?Run
    {
        return Run::for($this->server()->id, 'fastdl');
    }

    public function polling(): bool
    {
        return (bool) $this->run()?->isRunning();
    }

    private function url(): string
    {
        return rtrim((string) config('dutc-games.fastdl.public_url'), '/') . '/' . $this->server()->uuid_short . '/';
    }

    public function getSubheading(): string
    {
        $folders = implode(', ', (array) config('dutc-games.fastdl.folders'));
        $text = "Copies $folders to the panel's download server, so players get them quickly instead of from the game server. Anyone with the link can download these files. Put this line in your server.cfg: sv_downloadurl \"{$this->url()}\"";
        $run = $this->run();

        if ($run?->isRunning()) {
            return "$text. Syncing, started {$run->started_at->diffForHumans()}.";
        }
        if (!$run) {
            return "$text. Not synced yet.";
        }

        $data = (array) $run->data;
        $when = $run->finished_at?->diffForHumans() ?? 'a while ago';
        if ($run->error) {
            return "$text. The last sync failed ($when): {$run->error}";
        }

        return "$text. Last sync $when: " . (int) ($data['uploaded'] ?? 0) . ' sent, ' . (int) ($data['removed'] ?? 0) . ' removed, ' . count((array) ($data['files'] ?? [])) . ' files in all.'
            . (($tooBig = (int) ($data['too_big'] ?? 0)) ? " $tooBig over " . config('dutc-games.fastdl.max_file_mb') . ' MB were left out.' : '');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sync')
                ->label('Sync now')
                ->tooltip('Sync now')
                ->icon('tabler-cloud-upload')
                ->disabled(fn () => $this->polling())
                ->authorize(fn () => $this->can(SubuserPermission::FileReadContent))
                ->action(fn () => $this->attempt(function () {
                    if (!Run::start($this->server()->id, 'fastdl')) {
                        throw new RuntimeException('A sync is already running.');
                    }
                    SyncFastDl::dispatch($this->server()->id);

                    return 'Sync started';
                }, 'Could not start the sync')),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function (?string $search, int|string $page, int|string $recordsPerPage) {
                $rows = [];
                foreach ((array) ($this->run()?->data['files'] ?? []) as $path => $signature) {
                    if (blank($search) || str_contains(mb_strtolower($path), mb_strtolower($search))) {
                        $rows[$path] = ['path' => $path, 'size' => (int) strtok($signature, ':')];
                    }
                }

                return static::page($rows, $page, $recordsPerPage);
            })
            ->searchable()
            ->columns([
                TextColumn::make('path')->label('File')->wrap(),
                TextColumn::make('size')->label('Size')->formatStateUsing(fn ($state) => convert_bytes_to_readable((int) $state, 1)),
            ])
            ->emptyStateHeading('Nothing synced yet')
            ->emptyStateDescription('Press Sync now to copy this server\'s content.')
            ->emptyStateIcon('tabler-cloud-upload');
    }
}
