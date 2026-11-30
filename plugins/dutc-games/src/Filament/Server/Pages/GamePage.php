<?php

namespace WindingDuke77\DutcGames\Filament\Server\Pages;

use App\Enums\SubuserPermission;
use App\Models\Server;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Pagination\LengthAwarePaginator;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use WindingDuke77\DutcGames\Games;

/** A server page that shows only on servers whose egg fits its tool (see config/dutc-games.php). */
abstract class GamePage extends Page implements HasTable
{
    use InteractsWithTable;

    /** Key in config/dutc-games.php whose egg rule decides where the page shows. */
    protected static string $tool;

    protected string $view = 'dutc-games::page';

    // After Pelican's own pages: with no sort a page goes first, and opening the server lands on it, not Console.
    protected static ?int $navigationSort = 20;

    public string $tab = '';

    public static function canAccess(): bool
    {
        $server = Filament::getTenant();

        return $server instanceof Server && Games::fits(static::$tool, $server->egg) && (bool) user()?->can(static::viewPermission(), $server);
    }

    protected static function viewPermission(): SubuserPermission
    {
        return SubuserPermission::FileRead;
    }

    public function mount(): void
    {
        $this->tab = array_key_first($this->tabs()) ?? '';
    }

    /** @return array<string, string> tab key => label, shown above the table */
    public function tabs(): array
    {
        return [];
    }

    public function updatedTab(): void
    {
        if (!array_key_exists($this->tab, $this->tabs())) {
            $this->tab = array_key_first($this->tabs()) ?? '';
        }

        $this->resetTable();
    }

    /** True while something runs in the background, so the page refreshes itself. */
    public function polling(): bool
    {
        return false;
    }

    protected function server(): Server
    {
        /** @var Server $server */
        $server = Filament::getTenant();

        return $server;
    }

    protected function can(SubuserPermission ...$permissions): bool
    {
        foreach ($permissions as $permission) {
            if (!user()?->can($permission, $this->server())) {
                return false;
            }
        }

        return true;
    }

    /** Runs $work and says how it went; messages of expected problems go to the user, anything else to the log. */
    protected function attempt(callable $work, string $failed = 'That did not work'): void
    {
        try {
            $done = $work();
        } catch (InvalidArgumentException|RuntimeException $exception) {
            Notification::make()->title($failed)->body($exception->getMessage())->danger()->send();

            return;
        } catch (Throwable $exception) {
            report($exception);
            Notification::make()->title($failed)->body('Something went wrong talking to the node or the website. Try again in a minute.')->danger()->send();

            return;
        }

        if (is_string($done)) {
            Notification::make()->title($done)->success()->send();
        }
    }

    /** @param array<int|string, array<string, mixed>> $rows */
    protected static function page(array $rows, int|string $page, int|string $perPage): LengthAwarePaginator
    {
        $perPage = max(1, (int) $perPage);

        return new LengthAwarePaginator(array_slice($rows, (max(1, (int) $page) - 1) * $perPage, $perPage, true), count($rows), $perPage, (int) $page);
    }
}
