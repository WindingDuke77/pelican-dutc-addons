<?php

namespace WindingDuke77\DutcStatus;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use WindingDuke77\DutcStatus\Jobs\Heartbeat;
use WindingDuke77\DutcStatus\Jobs\SendAlerts;
use WindingDuke77\DutcStatus\Models\Item;
use WindingDuke77\DutcStatus\Models\Page;

/**
 * Tells a page's owner when its rows go down and when they work again. A problem is told once it has lasted the page's
 * wait (2 minutes unless changed), together with everything else on that page that is down, so things that fail
 * together make one message. A problem over before then sends nothing. Run by the Checker after each round.
 */
final class Alerts
{
    /** Discord's own webhook addresses only, so a page cannot make the panel post anywhere else. */
    public const DISCORD = '#^https://(?:ptb\.|canary\.)?discord(?:app)?\.com/api/webhooks/\d{1,25}/[\w-]{20,100}$#';

    // dutc_status_incidents.alerted
    private const NEW = 0;
    private const TOLD = 1;
    private const DONE = 2;

    public static function run(int $now): void
    {
        $rows = DB::table('dutc_status_incidents')->where('alerted', '<', self::DONE)->get();
        if ($rows->isEmpty()) {
            return;
        }
        $items = Item::query()->with('page.user')->whereKey($rows->pluck('item_id')->unique()->all())->get()->keyBy('id');
        // Without a working queue, the alert that the queue is down could never be sent, so then they go straight away.
        // So too while a job holds the worker: it may be another add-on's that runs for an hour.
        $queued = Item::query()->where('page_id', Page::main()->id)->where('kind', 'jobs')->value('state') !== 'down' && !cache()->has(Heartbeat::BUSY);
        foreach ($rows->groupBy(fn (object $row) => $items[$row->item_id]->page_id ?? 0) as $rows) {
            self::page($items[$rows->first()->item_id]->page ?? null, $rows, $items, $now, $queued);
        }
    }

    private static function page(?Page $page, Collection $rows, Collection $items, int $now, bool $queued): void
    {
        $wait = 60 * max(0, min(60, (int) ($page?->alerts['wait'] ?? 2)));
        $over = $rows->whereNotNull('ended');
        $open = $rows->whereNull('ended')->where('alerted', self::NEW);
        $due = $open->contains(fn (object $row) => $row->began <= $now - $wait);
        $back = $over->where('alerted', self::TOLD);

        // Short problems, and pages that tell nobody, are only marked.
        $tells = config('dutc-status.alerts') && $page?->served() && self::targets($page);
        self::mark($over->pluck('id'), self::DONE);
        if (!$due && $back->isEmpty()) {
            return;
        }
        if (!$tells) {
            self::mark($open->pluck('id'), self::DONE);

            return;
        }
        $label = fn (object $row) => $items[$row->item_id]->label;
        $down = $due ? $open->map(fn (object $row) => ['label' => $label($row), 'since' => (int) $row->began])->unique('label')->values()->all() : [];
        $up = $back->map(fn (object $row) => ['label' => $label($row), 'for' => (int) $row->ended - (int) $row->began])->unique('label')->values()->all();
        if ($due) {
            self::mark($open->pluck('id'), self::TOLD);
        }
        $queued ? SendAlerts::dispatch($page->id, $down, $up) : SendAlerts::dispatchSync($page->id, $down, $up);
    }

    /** Whether the page tells anyone at all. */
    public static function targets(Page $page): bool
    {
        $alerts = $page->alerts ?? [];

        return filled($alerts['discord'] ?? null) || filled($alerts['emails'] ?? null) || !empty($alerts['email']) || !empty($alerts['panel']);
    }

    private static function mark(Collection $ids, int $state): void
    {
        if ($ids->isNotEmpty()) {
            DB::table('dutc_status_incidents')->whereIn('id', $ids->all())->update(['alerted' => $state]);
        }
    }
}
