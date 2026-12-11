<?php

namespace WindingDuke77\DutcStatus;

use App\Facades\Activity;
use App\Models\Server;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;
use WindingDuke77\DutcStatus\Models\Item;
use WindingDuke77\DutcStatus\Models\Page;

/**
 * A server in maintenance: its rows show as Maintenance, count no down time and send no alerts, and its pages show a
 * notice. It ends at its end time, which the Checker looks for each minute, or by hand.
 *
 * Other add-ons may call Maintenance::active without depending on this one: check class_exists first.
 */
final class Maintenance
{
    public const TABLE = 'dutc_status_maintenance';

    /** Whether the server is in maintenance now. Cached, so it costs at most one query. */
    public static function active(Server $server): bool
    {
        return self::of($server) !== null;
    }

    /** @return ?array{message: ?string, ends: ?int} the server's maintenance, while it lasts */
    public static function of(Server $server): ?array
    {
        if (!config('dutc-status.maintenance')) {
            return null;
        }
        try {
            $row = cache()->remember(self::key($server->id), 600, function () use ($server) {
                $row = DB::table(self::TABLE)->where('server_id', $server->id)->first(['message', 'ends_at']);

                // false, not null: the cache keeps no null, so "none" would be asked again each time.
                return $row ? ['message' => $row->message, 'ends' => self::stamp($row->ends_at)] : false;
            });
        } catch (Throwable) {
            return null; // Its table is not there yet. Another add-on asking must never fail for that.
        }

        return $row && self::activeAt($row['ends'], time()) ? $row : null;
    }

    /** A maintenance that has started lasts until its end time, or until someone ends it when it has none. */
    public static function activeAt(?int $ends, int $now): bool
    {
        return $ends === null || $ends > $now;
    }

    public static function start(Server $server, ?string $message, ?DateTimeInterface $ends, ?User $by): void
    {
        $message = filled($message) ? mb_substr(trim($message), 0, 500) : null;
        DB::table(self::TABLE)->updateOrInsert(['server_id' => $server->id], [
            'message' => $message, 'ends_at' => $ends ? now()->setTimestamp($ends->getTimestamp()) : null, 'started_by' => $by?->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Activity::event('server:maintenance.start')->subject($server)
            ->property(['message' => (string) $message, 'ends' => $ends ? now()->setTimestamp($ends->getTimestamp())->toDateTimeString() : 'when ended by hand'])->log();
        self::forget($server);
    }

    public static function end(Server $server, bool $byHand = true): void
    {
        if (!DB::table(self::TABLE)->where('server_id', $server->id)->delete()) {
            return;
        }
        Activity::event('server:maintenance.end')->subject($server)->property('how', $byHand ? 'by hand' : 'at its end time')->log();
        self::forget($server);
    }

    /** Each minute, from the Checker: maintenance past its end time is over. */
    public static function expire(int $now): void
    {
        if (!config('dutc-status.maintenance')) {
            return;
        }
        $ids = DB::table(self::TABLE)->whereNotNull('ends_at')->where('ends_at', '<=', now()->setTimestamp($now))->pluck('server_id');
        foreach (Server::query()->whereKey($ids->all())->get() as $server) {
            self::end($server, byHand: false);
        }
    }

    /** @return list<int> the server rows, on every page, whose server is in maintenance now */
    public static function items(int $now): array
    {
        if (!config('dutc-status.maintenance')) {
            return [];
        }

        return Item::query()->where('kind', 'server')->whereIn('server_id', self::current($now)->select('server_id'))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @param  iterable<int>  $servers
     * @return array<int, array{message: ?string, until: ?int}> by server id, for those in maintenance now
     */
    public static function notices(iterable $servers, int $now): array
    {
        if (!config('dutc-status.maintenance')) {
            return [];
        }

        return self::current($now)->whereIn('server_id', collect($servers)->all())->get()
            ->mapWithKeys(fn (object $row) => [(int) $row->server_id => [
                'message' => $row->message, 'until' => self::stamp($row->ends_at),
            ]])->all();
    }

    private static function current(int $now): Builder
    {
        return DB::table(self::TABLE)->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()->setTimestamp($now)));
    }

    /** Stored in the panel's time zone, as Laravel writes dates. */
    private static function stamp(?string $at): ?int
    {
        return $at === null ? null : Carbon::parse($at)->getTimestamp();
    }

    private static function key(int $server): string
    {
        return "dutc-status.maintenance.$server";
    }

    /** The cached answer, and the pages that show the server, see the change at once. */
    private static function forget(Server $server): void
    {
        cache()->forget(self::key($server->id));
        Item::query()->where('server_id', $server->id)->pluck('page_id')->unique()->each(fn ($page) => cache()->forget(Page::dataKey((int) $page)));
    }
}
