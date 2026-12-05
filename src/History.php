<?php

namespace WindingDuke77\DutcStatus;

use Illuminate\Support\Facades\DB;
use WindingDuke77\DutcStatus\Models\Page;

/** 90 days of uptime, a day of answer times and the problems found. Written by one job at a time. */
final class History
{
    public const DAYS = 90;

    /** @param  array<int, array{up: bool, ms?: ?int}>  $readings  what each item read this minute */
    public static function add(array $readings, int $now): void
    {
        $day = intdiv($now, 86400);
        foreach (array_chunk($readings, 200, true) as $chunk) {
            DB::transaction(function () use ($chunk, $now, $day): void {
                // An item may have been deleted since it was read. The others stay until this is written.
                $ids = DB::table('dutc_status_items')->whereIn('id', array_keys($chunk))->sharedLock()->pluck('id')->all();
                $up = array_values(array_filter($ids, fn (int $id) => $chunk[$id]['up']));
                $down = array_values(array_diff($ids, $up));

                DB::table('dutc_status_days')->insertOrIgnore(array_map(fn (int $id) => ['item_id' => $id, 'day' => $day, 'up' => 0, 'total' => 0], $ids));
                DB::table('dutc_status_days')->where('day', $day)->whereIn('item_id', $up)->incrementEach(['up' => 1, 'total' => 1]);
                DB::table('dutc_status_days')->where('day', $day)->whereIn('item_id', $down)->increment('total');
                DB::table('dutc_status_samples')->insert(array_map(fn (int $id) => ['item_id' => $id, 'at' => $now, 'ms' => $chunk[$id]['ms']],
                    array_values(array_filter($up, fn (int $id) => isset($chunk[$id]['ms'])))));

                $open = DB::table('dutc_status_incidents')->whereIn('item_id', $down)->whereNull('ended')->pluck('item_id')->all();
                DB::table('dutc_status_incidents')->insert(array_map(fn (int $id) => ['item_id' => $id, 'began' => $now], array_values(array_diff($down, $open))));
                self::close($up, $now);
            });
        }
    }

    /**
     * The problem is over: it works again, someone turned the thing off, or planned maintenance began (quietly: no
     * "working again" alert then).
     *
     * @param  list<int>  $items
     */
    public static function close(array $items, int $now, bool $quietly = false): void
    {
        DB::table('dutc_status_incidents')->whereIn('item_id', $items)->whereNull('ended')->update(['ended' => $now] + ($quietly ? ['alerted' => 2] : []));
    }

    public static function prune(int $now): void
    {
        DB::table('dutc_status_samples')->where('at', '<', $now - 90000)->delete();
        DB::table('dutc_status_days')->where('day', '<', intdiv($now, 86400) - self::DAYS - 10)->delete();
        DB::table('dutc_status_incidents')->where('ended', '<', $now - self::DAYS * 86400)->delete();
        // The pages of a deleted user go with them, but nothing tells the add-on (see Models\Page).
        DB::table('dutc_status_items')->whereNotNull('page_id')->whereNotIn('page_id', Page::query()->select('id'))->delete();
    }

    /**
     * For each item: 90 days (a share of 1, or null for no data), the uptime over them, and 48 half-hour answer times.
     *
     * @param  list<int>  $items
     * @return array<int, array{days: list<array{day: int, up: ?float}>, uptime: ?float, speed: list<?int>}>
     */
    public static function read(array $items, int $now): array
    {
        $today = intdiv($now, 86400);
        $days = DB::table('dutc_status_days')->whereIn('item_id', $items)->where('day', '>', $today - self::DAYS)->where('total', '>', 0)->get()->groupBy('item_id');

        // Averaged in the database, because a day is 1440 rows for each item. The start is a whole number, so it is safe in the query.
        [$at, $start] = [DB::getQueryGrammar()->wrap('at'), $now - 86400];
        $slot = "($at - $start) - (($at - $start) % 1800)";
        $speed = [];
        foreach (DB::table('dutc_status_samples')->whereIn('item_id', $items)->where('at', '>=', $start)->groupByRaw("item_id, $slot")->selectRaw("item_id, $slot as slot, avg(ms) as ms")->get() as $row) {
            $speed[$row->item_id][min(47, intdiv((int) $row->slot, 1800))] = (int) round((float) $row->ms);
        }

        $result = [];
        foreach ($items as $item) {
            $rows = ($days[$item] ?? collect())->keyBy('day');
            $total = $rows->sum('total');
            $result[$item] = [
                'days' => array_map(fn (int $day) => ['day' => $day * 86400, 'up' => isset($rows[$day]) ? round($rows[$day]->up / $rows[$day]->total, 5) : null], range($today - self::DAYS + 1, $today)),
                'uptime' => $total ? round(100 * $rows->sum('up') / $total, 3) : null,
                'speed' => array_map(fn (int $slot) => $speed[$item][$slot] ?? null, range(0, 47)),
            ];
        }

        return $result;
    }
}
