<?php

namespace WindingDuke77\DutcFiles\Filament\Server\Pages;

use App\Enums\SubuserPermission;
use App\Facades\Activity;
use App\Filament\Server\Resources\Files\Pages\EditFiles;
use App\Filament\Server\Resources\Files\Pages\ListFiles;
use App\Models\Server;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Livewire\Attributes\Url;
use Throwable;
use WindingDuke77\DutcFiles\Services\TextSearch;

/** Search text inside the files of a folder and the folders below it. */
class SearchText extends Page
{
    protected static ?string $slug = 'search-text';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'dutc-files::search-text';

    #[Url]
    public string $path = '/';

    public string $needle = '';

    public bool $regex = false;

    /** @var array{results: array<int, array{file: string, line: int, text: string}>, files: int, skipped: int, stopped: ?string}|null */
    public ?array $found = null;

    public function getTitle(): string
    {
        return 'Search text';
    }

    public function getSubheading(): ?string
    {
        return 'Looks inside the text files in ' . $this->folder() . ' and the folders below it. Up to '
            . TextSearch::MAX_FILES . ' files of up to ' . (TextSearch::MAX_BYTES / 1024) . ' KB each; logs, worlds, caches and the trash are skipped.';
    }

    public static function canAccess(): bool
    {
        $server = Filament::getTenant();

        return config('dutc-files.text_search') && $server instanceof Server && (bool) user()?->can(SubuserPermission::FileRead, $server);
    }

    public function search(): void
    {
        $this->validate(['needle' => 'required|string|max:200']);

        $matches = TextSearch::matcher($this->needle, $this->regex);
        if (!$matches) {
            $this->addError('needle', 'That is not a valid regular expression.');

            return;
        }

        try {
            $this->found = app(TextSearch::class)->run($this->server(), $this->folder(), $matches);
        } catch (Throwable $exception) {
            report($exception);
            Notification::make()->title('Could not search the files')->body('The node did not answer. Try again in a moment.')->danger()->send();

            return;
        }

        Activity::event('server:file.search-text')->property(['directory' => $this->folder(), 'files' => $this->found['files']])->log();
    }

    public function editUrl(string $file): string
    {
        return EditFiles::getUrl(['path' => $file], tenant: $this->server());
    }

    public function filesUrl(): string
    {
        return ListFiles::getUrl(['path' => $this->folder()], tenant: $this->server());
    }

    /** The folder from the address: always absolute, never above the server folder. */
    public function folder(): string
    {
        $path = '/' . trim(str_replace('\\', '/', $this->path), '/');

        return str_contains($path, '..') ? '/' : $path;
    }

    private function server(): Server
    {
        /** @var Server */
        return Filament::getTenant();
    }
}
