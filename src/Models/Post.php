<?php

namespace WindingDuke77\DutcStatus\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Something written on a page by hand: a notice, a problem with its updates, or planned maintenance. Maintenance does
 * not count as down time and sends no alerts; when it starts, the problems of its rows are closed (Checker::save).
 *
 * @property int $id
 * @property int $page_id
 * @property string $kind notice, problem or maintenance
 * @property string $title
 * @property ?string $body
 * @property ?list<array{at: int, text: string}> $updates
 * @property ?list<int> $items the rows it is about; empty is the whole page
 * @property Carbon $starts_at
 * @property ?Carbon $ends_at
 * @property Page $page
 */
class Post extends Model
{
    protected $table = 'dutc_status_posts';

    protected $guarded = ['id'];

    public const KINDS = ['notice' => 'Notice', 'problem' => 'Problem', 'maintenance' => 'Maintenance'];

    protected function casts(): array
    {
        return ['updates' => 'array', 'items' => 'array', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        $forget = fn (Post $post) => cache()->forget(Page::dataKey($post->page_id));
        static::saved($forget);
        static::deleted($forget);
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    /** Over: a problem fixed, maintenance done, a notice taken down. */
    public function ended(?int $now = null): bool
    {
        return $this->ends_at !== null && $this->ends_at->getTimestamp() <= ($now ?? time());
    }

    public function addUpdate(string $text): void
    {
        $this->updates = [...($this->updates ?? []), ['at' => time(), 'text' => $text]];
        $this->save();
    }

    /** @return list<int> the shown rows under maintenance right now, on every page */
    public static function maintenance(int $now): array
    {
        $at = Carbon::createFromTimestamp($now);
        $posts = static::query()->where('kind', 'maintenance')->where('starts_at', '<=', $at)->where('ends_at', '>', $at)->get(['page_id', 'items']);
        // Only the post's own page: a row id sent for another page puts nothing there into maintenance.
        $rows = $posts->flatMap(fn (Post $post) => DB::table('dutc_status_items')->where('page_id', $post->page_id)
            ->when($post->items, fn ($query) => $query->whereIn('id', $post->items))->pluck('id'));

        return $rows->map(fn ($id) => (int) $id)->unique()->values()->all();
    }
}
