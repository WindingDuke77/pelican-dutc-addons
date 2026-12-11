<?php

namespace WindingDuke77\DutcStatus;

use App\Models\Backup;
use App\Models\Schedule;
use Cron\CronExpression;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;
use WindingDuke77\DutcStatus\Models\Item;
use WindingDuke77\DutcStatus\Models\Page;
use WindingDuke77\DutcStatus\Models\Post;

/** Everything a visitor gets: labels, states and numbers. No address, hostname, id or name of a person or server. */
final class PageData
{
    /** For a visitor who may see it. Kept for half a minute, so many visitors cost no more than one. */
    public static function for(Page $page): array
    {
        return ['now' => time()] + cache()->remember(Page::dataKey($page->id), 30, fn () => self::build($page));
    }

    /** @return array<string, mixed> */
    public static function build(Page $page, ?int $now = null): array
    {
        $now ??= time();
        $items = $page->items()->where('shown', true)->orderBy('sort')->orderBy('id')->get();
        $history = History::read($items->modelKeys(), $now);
        // Read now, not at the next check, so starting maintenance shows at once.
        $paused = Maintenance::notices($items->where('kind', 'server')->pluck('server_id'), $now);

        return [
            'intro' => $page->intro,
            'footer' => $page->footer ? ['text' => $page->footer, 'url' => $page->footer_url] : null,
            'now' => $now,
            'checked' => cache()->get(Checker::CHECKED),
            'online' => !cache()->get(Checker::PAUSED),
            'groups' => $items->groupBy('section')->map(fn (Collection $group, string $section) => [
                'label' => $section,
                'items' => $group->map(fn (Item $item) => [
                    'label' => $item->label, 'note' => $item->note, 'kind' => $item->kind === 'server' ? 'game' : 'row',
                    'state' => Judge::shown($item->state, $item->kind === 'server' && isset($paused[$item->server_id])),
                ] + ($item->kind === 'server' ? array_filter($paused[$item->server_id] ?? []) : []) + self::numbers($page, $item) + $history[$item->id])->values()->all(),
            ])->values()->all(),
            // The load and certificates of the machines are the panel owner's, so no other page has them.
            'machines' => $page->isMain() && $page->shows('machines') ? cache()->get(Checker::MACHINES, []) : [],
            'backups' => $page->shows('backups') ? self::backups($page, $items, $now) : [],
            'certificates' => $page->isMain() && $page->shows('certificates') ? Checker::savedCertificates() : [],
            'incidents' => DB::table('dutc_status_incidents')->whereIn('item_id', $items->modelKeys())
                ->where(fn ($query) => $query->where('began', '>', $now - 14 * 86400)->orWhereNull('ended'))
                ->orderByDesc('began')->limit(40)->get()
                ->map(fn ($row) => ['label' => $items->find($row->item_id)->label, 'began' => (int) $row->began, 'ended' => $row->ended === null ? null : (int) $row->ended])->all(),
            'posts' => config('dutc-status.posts') ? self::posts($page, $items, $now) : [],
        ];
    }

    /**
     * What is written on the page: shown now, planned maintenance, and problems and maintenance of the last 14 days.
     * Rows by their label; a row that is not shown is left out.
     */
    private static function posts(Page $page, Collection $items, int $now): array
    {
        $at = fn (?\DateTimeInterface $time) => $time?->getTimestamp();

        return $page->posts()
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()->setTimestamp($now - 14 * 86400)))
            ->where(fn ($query) => $query->where('kind', 'maintenance')->orWhere('starts_at', '<=', now()->setTimestamp($now)))
            ->orderByDesc('starts_at')->limit(30)->get()
            ->reject(fn (Post $post) => $post->kind === 'notice' && $post->ended($now))
            ->map(fn (Post $post) => [
                'kind' => $post->kind, 'title' => $post->title, 'body' => $post->body,
                'rows' => collect($post->items ?? [])->map(fn ($id) => $items->find($id)?->label)->filter()->values()->all(),
                'starts' => $at($post->starts_at), 'ends' => $at($post->ends_at),
                'updates' => array_values(array_map(fn (array $update) => ['at' => (int) $update['at'], 'text' => (string) $update['text']], $post->updates ?? [])),
            ])->values()->all();
    }

    /** @return array<string, int|float> only the figures the page draws */
    private static function numbers(Page $page, Item $item): array
    {
        $allowed = ['ms', 'cpu', 'mem', 'mem_limit', 'running_ms', ...($page->shows('players') ? ['players', 'max'] : [])];

        return array_filter(array_intersect_key($item->reading ?? [], array_flip($allowed)), 'is_numeric');
    }

    /** Shown servers that have a backup or a backup schedule. On a person's page, only where they may see the backups. */
    private static function backups(Page $page, Collection $items, int $now): array
    {
        $servers = $items->where('kind', 'server');
        if (!$page->isMain()) {
            $servers = $servers->whereIn('server_id', $page->user ? Access::servers($page->user, 'backup.read') : []);
        }
        $ids = $servers->pluck('server_id');
        $made = Backup::query()->whereIn('server_id', $ids)->where('is_successful', true)->orderByDesc('completed_at')->get(['server_id', 'bytes', 'completed_at'])->groupBy('server_id');
        $schedules = Schedule::query()->whereIn('server_id', $ids)->where('is_active', true)->whereHas('tasks', fn ($query) => $query->where('action', 'backup'))->get()->groupBy('server_id');

        return $servers->filter(fn (Item $item) => isset($made[$item->server_id]) || isset($schedules[$item->server_id]))->map(function (Item $item) use ($made, $schedules, $now): array {
            $kept = $made[$item->server_id] ?? collect();
            $every = ($schedules[$item->server_id] ?? collect())->map(fn (Schedule $schedule) => self::interval($schedule))->filter()->min();
            $latest = $kept->first();

            return ['label' => $item->label, 'every' => $every, 'kept' => $kept->count()]
                + ($latest ? ['at' => $latest->completed_at?->getTimestamp() ?? $now, 'size' => (int) $latest->bytes] : []);
        })->values()->all();
    }

    /** Seconds between two runs of a schedule, or null when it cannot be read. */
    private static function interval(Schedule $schedule): ?int
    {
        try {
            $cron = new CronExpression("$schedule->cron_minute $schedule->cron_hour $schedule->cron_day_of_month $schedule->cron_month $schedule->cron_day_of_week");

            return $cron->getNextRunDate('now', 1)->getTimestamp() - $cron->getNextRunDate()->getTimestamp();
        } catch (Throwable) {
            return null;
        }
    }
}
