<?php

namespace WindingDuke77\DutcGames\Filament\Server\Pages;

use App\Enums\SubuserPermission;
use App\Exceptions\Http\Server\FileSizeTooLargeException;
use App\Exceptions\Repository\FileNotEditableException;
use App\Facades\Activity;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use InvalidArgumentException;
use Throwable;
use WindingDuke77\DutcGames\Games;
use WindingDuke77\DutcGames\Services\BackupFirst;
use WindingDuke77\DutcGames\Services\Steam;

/**
 * Garry's Mod Workshop: writes workshop.lua (resource.AddWorkshop, so players download the addons) and
 * downloads items that Steam serves as a plain file. Most items are only on Steam's content servers,
 * which need SteamCMD; the egg's Workshop collection setting does that when the server starts.
 */
class Workshop extends GamePage
{
    protected static string $tool = 'workshop';

    protected static ?string $slug = 'workshop';

    protected static string|BackedEnum|null $navigationIcon = 'tabler-brand-steam';

    protected static ?string $navigationLabel = 'Workshop';

    protected bool $nodeDown = false;

    protected static function viewPermission(): SubuserPermission
    {
        return SubuserPermission::FileReadContent;
    }

    public function getTitle(): string
    {
        return 'Workshop';
    }

    public function getSubheading(): string
    {
        return 'The addons below are in ' . $this->luaFile() . ', so players download them when they join. The server itself gets Workshop addons from the Workshop collection on the Startup page, or from Download to server for the few items Steam offers as a plain file.';
    }

    private function luaFile(): string
    {
        return trim((string) config('dutc-games.workshop.lua_file'), '/');
    }

    /** @return string[] */
    private function currentIds(bool $forWrite = false): array
    {
        try {
            return Steam::luaIds((string) Games::daemon($this->server(), 15)->getContent('/' . $this->luaFile(), 512 * 1024));
        } catch (FileNotFoundException) {
            return [];
        } catch (FileSizeTooLargeException|FileNotEditableException $exception) {
            // Keep must not read an unreadable file as empty: the write would then wipe the addons in it.
            throw_if($forWrite, new InvalidArgumentException($this->luaFile() . ' is over 512 KB or cannot be read, so the addons in it cannot be kept. Nothing was written. Turn off Keep to replace the file, or make it smaller first.'));
            throw_unless($exception instanceof FileSizeTooLargeException, $exception);

            return [];
        }
    }

    protected function getHeaderActions(): array
    {
        $ids = Textarea::make('ids')
            ->label('Collection or addons')
            ->helperText('A Workshop collection link or ID, or addon links or IDs. One per line, or separated by commas.')
            ->rows(5)
            ->required()
            ->maxLength(20000);

        return [
            Action::make('write')
                ->label('Write workshop.lua')
                ->tooltip('Write workshop.lua')
                ->icon('tabler-file-code')
                ->modalHeading('Write workshop.lua')
                ->modalDescription('Players download these addons when they join. Collections are replaced by the addons in them. The file is written again from scratch, so comments in it are lost.')
                ->authorize(fn () => $this->can(SubuserPermission::FileCreate, SubuserPermission::FileUpdate) && Games::safePath($this->luaFile()))
                ->schema([$ids, Toggle::make('keep')->label('Keep the addons already in the file')->default(true)])
                ->action(fn (array $data) => $this->attempt(fn () => $this->write((string) $data['ids'], (bool) $data['keep']), 'Could not write workshop.lua')),
            Action::make('download')
                ->label('Download to server')
                ->tooltip('Download to server')
                ->icon('tabler-download')
                ->modalHeading('Download Workshop items to the server')
                ->modalDescription('Items Steam offers as a plain file are saved in ' . config('dutc-games.workshop.download_folder') . '. Items only on Steam\'s content servers need SteamCMD; the list afterwards says which.')
                ->authorize(fn () => $this->can(SubuserPermission::FileCreate) && Games::safePath(trim((string) config('dutc-games.workshop.download_folder'), '/')))
                ->schema(fn () => [$ids, ...BackupFirst::fields($this->server())])
                ->action(fn (array $data) => $this->attempt(fn () => $this->download((string) $data['ids'], !empty($data['backup_first'])), 'Could not download')),
        ];
    }

    /** @return string[] item ids, collections expanded */
    private function resolve(string $input): array
    {
        [$ids, $bad] = Steam::parseIds($input);
        if ($bad) {
            throw new InvalidArgumentException('These are not Workshop links or IDs: ' . implode(', ', array_slice($bad, 0, 5)));
        }
        if (!$ids) {
            throw new InvalidArgumentException('Enter at least one Workshop link or ID.');
        }

        return app(Steam::class)->expand($ids);
    }

    private function write(string $input, bool $keep): string
    {
        $ids = array_values(array_unique([...($keep ? $this->currentIds(true) : []), ...$this->resolve($input)]));
        $app = (int) config('dutc-games.workshop.app_id', 4000);
        $details = app(Steam::class)->details($ids);

        $titles = [];
        foreach ($ids as $id) {
            if (($details[$id]['app'] ?? null) === $app) {
                $titles[$id] = $details[$id]['title'];
            }
        }
        $skipped = count($ids) - count($titles);

        $daemon = Games::daemon($this->server(), 30);
        $file = $this->luaFile();
        Games::makeFolders($daemon, dirname($file));
        $daemon->putContent('/' . $file, Steam::workshopLua($titles, now()->format('j M Y')));
        Activity::event('server:file.write')->property('file', '/' . $file)->log();

        if ($skipped) {
            Notification::make()->title("Left out $skipped " . ($skipped === 1 ? 'item' : 'items'))->body('Not found, private, or not for this game.')->warning()->send();
        }

        return 'Saved ' . count($titles) . ' ' . (count($titles) === 1 ? 'addon' : 'addons') . " to $file";
    }

    private function download(string $input, bool $backupFirst = false): ?string
    {
        $ids = $this->resolve($input);
        if ($backupFirst && BackupFirst::offered($this->server())) {
            BackupFirst::make($this->server(), 'Before mod install: Workshop ' . implode(', ', array_slice($ids, 0, 10)));
        }
        $details = app(Steam::class)->details($ids);
        $folder = trim((string) config('dutc-games.workshop.download_folder'), '/');
        $daemon = Games::daemon($this->server());
        $saved = [];
        $steamcmd = [];
        $failed = [];

        foreach ($ids as $id) {
            $item = $details[$id] ?? null;
            $url = self::directUrl($item['file_url'] ?? '');
            $name = $id . '_' . basename(str_replace('\\', '/', (string) ($item['file_name'] ?? '')));
            $legacyGma = ($item['app'] ?? 0) === 4000 && str_ends_with(strtolower($name), '.gma');

            if (!$url || !Games::safeName($name) || $name === "{$id}_" || ($legacyGma && $item['size'] > Steam::MAX_UNPACKED)) {
                $steamcmd[] = $item ? "{$item['title']} ($id)" : "$id (not found or private)";

                continue;
            }

            try {
                if (!$saved && !$failed) {
                    Games::makeFolders($daemon, $folder);
                }
                if ($legacyGma) {
                    $daemon->putContent("/$folder/$name", app(Steam::class)->unpackLegacyGma($url));
                    Activity::event('server:file.write')->property(['file' => "/$folder/$name", 'url' => $url])->log();
                } else {
                    $daemon->pull($url, '/' . $folder, ['filename' => $name, 'foreground' => true]);
                    Activity::event('server:file.pull')->property(['directory' => '/' . $folder, 'url' => $url])->log();
                }
                $saved[] = $name;
            } catch (Throwable $exception) {
                // Node and HTTP errors are not RuntimeExceptions; one failed item must not lose the list of the others.
                $failed[] = "{$item['title']} ($id): {$exception->getMessage()}";
            }
        }

        $list = fn (array $items) => implode(', ', array_slice($items, 0, 15)) . (count($items) > 15 ? ' and ' . (count($items) - 15) . ' more' : '');
        Notification::make()
            ->title($saved ? 'Saved ' . count($saved) . ' ' . (count($saved) === 1 ? 'file' : 'files') . " to $folder" : 'Nothing was downloaded')
            ->body(trim(($steamcmd ? 'These need SteamCMD, so add them to the Workshop collection on the Startup page instead: ' . $list($steamcmd) . '. ' : '') . ($failed ? 'Could not save: ' . $list($failed) : '')) ?: null)
            ->status($steamcmd || $failed ? 'warning' : 'success')
            ->persistent()
            ->send();

        return null;
    }

    /** Steam's plain file address, or null when the item is only on its content servers. */
    public static function directUrl(string $url): ?string
    {
        // Older items have an http address; the same files are served over https.
        $url = (string) preg_replace('~^http://~i', 'https://', trim($url));

        return Games::allowedUrl($url, ['steamusercontent.com']) ? $url : null;
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function (int|string $page, int|string $recordsPerPage) {
                try {
                    $ids = $this->currentIds();
                } catch (Throwable $exception) {
                    // The node is down or not answering: say so instead of an error page.
                    report($exception);
                    $this->nodeDown = true;

                    return static::page([], 1, 10);
                }
                try {
                    $details = $ids ? app(Steam::class)->details($ids) : [];
                    $missing = 'Not found or private';
                } catch (Throwable) {
                    $details = [];
                    $missing = 'Steam did not answer, try again later';
                }
                $rows = [];
                foreach ($ids as $id) {
                    $rows[$id] = ['id' => $id] + ($details[$id] ?? ['title' => $missing, 'size' => 0, 'file_url' => '']);
                }

                return static::page($rows, $page, $recordsPerPage);
            })
            ->columns([
                TextColumn::make('title')->label('Addon')->description(fn (array $record) => 'ID ' . $record['id'])
                    ->url(fn (array $record) => 'https://steamcommunity.com/sharedfiles/filedetails/?id=' . $record['id'], true),
                TextColumn::make('size')->label('Size')->formatStateUsing(fn ($state) => $state ? convert_bytes_to_readable((int) $state, 1) : ''),
                TextColumn::make('file_url')->label('Server download')
                    ->state(fn (array $record) => self::directUrl($record['file_url']) ? 'Plain file' : 'Needs SteamCMD')
                    ->badge()
                    ->color(fn (string $state) => $state === 'Plain file' ? 'success' : 'gray'),
            ])
            ->emptyStateHeading(fn () => $this->nodeDown ? 'The node did not answer' : 'No addons in workshop.lua')
            ->emptyStateDescription(fn () => $this->nodeDown ? 'Try again in a minute.' : 'Use Write workshop.lua to add a collection or addons.')
            ->emptyStateIcon('tabler-brand-steam');
    }
}
