<?php

namespace WindingDuke77\DutcAdmin\Filament\Admin\Pages;

use App\Enums\TablerIcon;
use App\Filament\Admin\Resources\Eggs\EggResource;
use App\Models\Egg;
use App\Services\Eggs\Sharing\EggImporterService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Browse Pelican's public egg index by category and import an egg with one click. */
class EggCatalog extends Page
{
    protected static ?string $slug = 'egg-catalog';

    protected static string|BackedEnum|null $navigationIcon = TablerIcon::Books;

    protected static ?int $navigationSort = 2;

    protected string $view = 'dutc-admin::egg-catalog';

    public string $search = '';

    public string $category = '';

    public static function getNavigationLabel(): string
    {
        return 'Egg Catalog';
    }

    public static function getNavigationGroup(): ?string
    {
        return EggResource::getNavigationGroup();
    }

    public function getTitle(): string
    {
        return 'Egg Catalog';
    }

    public function getSubheading(): ?string
    {
        return 'Game and app eggs published by the Pelican community. Import adds the egg to Eggs, where you can edit it.';
    }

    public static function canAccess(): bool
    {
        // The same permission Pelican's own egg import checks, so admin roles work too.
        return (bool) user()?->can('import egg');
    }

    public function import(string $url): void
    {
        abort_unless(static::canAccess(), 403);

        $entry = static::catalog()->firstWhere('url', $url);

        if (!$entry) {
            Notification::make()->title('That egg is not in the catalogue')->danger()->send();

            return;
        }

        try {
            $egg = app(EggImporterService::class)->fromUrl($url);
        } catch (Throwable $exception) {
            report($exception);
            Notification::make()->title("Could not import {$entry['name']}")->body($exception->getMessage())->danger()->send();

            return;
        }

        Notification::make()->title("Imported {$egg->name}")->success()->send();
    }

    public function refreshCatalog(): void
    {
        cache()->forget('dutc-admin.egg-catalog');
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $installed = Egg::query()->pluck('name')->map(fn (string $name) => mb_strtolower($name))->flip();
        $search = mb_strtolower(trim($this->search));

        $eggs = static::catalog()
            ->when($this->category !== '', fn (Collection $eggs) => $eggs->where('category', $this->category))
            ->when($search !== '', fn (Collection $eggs) => $eggs->filter(fn (array $egg) => str_contains(mb_strtolower($egg['name'] . ' ' . $egg['description']), $search)))
            ->map(fn (array $egg) => $egg + ['installed' => $installed->has(mb_strtolower($egg['name']))])
            ->values();

        return [
            'eggs' => $eggs,
            'categories' => static::catalog()->pluck('category')->unique()->sort()->values(),
            'total' => static::catalog()->count(),
        ];
    }

    /** @return Collection<int, array{name: string, description: string, category: string, url: string}> */
    public static function catalog(): Collection
    {
        $minutes = (int) config('dutc-admin.catalog_cache_minutes', 360);

        // Only a good fetch is cached, so one network hiccup does not leave the catalogue empty for hours.
        $eggs = cache()->get('dutc-admin.egg-catalog') ?? (function () use ($minutes): array {
            try {
                $index = Http::timeout(10)->connectTimeout(5)->get(config('panel.cdn.egg_index_url'))->throw()->json();
            } catch (Throwable $exception) {
                report($exception);

                return [];
            }

            $eggs = [];
            foreach ($index['nests'] ?? [] as $nest) {
                foreach ($nest['Eggs'] ?? [] as $egg) {
                    $url = $egg['download_url'] ?? null;

                    // Only eggs served from the Pelican eggs organisation on GitHub.
                    if (!is_string($url) || !str_starts_with($url, 'https://raw.githubusercontent.com/pelican-eggs/')) {
                        continue;
                    }

                    $eggs[] = [
                        'name' => (string) ($egg['egg']['name'] ?? 'Unnamed'),
                        'description' => (string) ($egg['egg']['description'] ?? ''),
                        'category' => (string) ($nest['nest_type'] ?? 'Other'),
                        'url' => $url,
                    ];
                }
            }

            if ($eggs) {
                cache()->put('dutc-admin.egg-catalog', $eggs, now()->addMinutes($minutes));
            }

            return $eggs;
        })();

        return collect($eggs)->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }
}
