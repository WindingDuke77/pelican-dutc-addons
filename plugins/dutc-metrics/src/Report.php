<?php

namespace WindingDuke77\DutcMetrics;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;

/** The monthly usage report: one month of a server's readings per hour, summed up, and who does not want it. */
final class Report
{
    public const OPTOUT = 'dutc_metrics_report_optout';

    /** Name of the tab on each user's profile with the on and off switch. */
    public const PROFILE_TAB = 'dutc-metrics-report';

    /** The month before the one $now is in, as Y-m, in the time zone $tz. */
    public static function lastMonth(int $now, string $tz): string
    {
        return (new DateTimeImmutable("@$now"))->setTimezone(new DateTimeZone($tz))->modify('first day of last month')->format('Y-m');
    }

    /** @return array{0: int, 1: int} start, and start of the next month, of a Y-m month in $tz */
    public static function range(string $month, string $tz): array
    {
        $start = new DateTimeImmutable("$month-01 00:00:00", new DateTimeZone($tz));

        return [$start->getTimestamp(), $start->modify('+1 month')->getTimestamp()];
    }

    /** "November 2026" */
    public static function label(string $month): string
    {
        return (new DateTimeImmutable("$month-01"))->format('F Y');
    }

    /**
     * Averages, peaks, disk and traffic of one server's rows per hour; null when there are none.
     *
     * @param  array<int, array<string, mixed>>  $rows  bucket, samples, cpu, cpu_max, memory, memory_max, disk, rx, tx
     * @return ?array{cpu: float, cpu_peak: float, memory: int, memory_peak: int, disk: int, disk_change: int, rx: int, tx: int, busiest: ?array{hour: int, cpu: float}}
     */
    public static function summarise(array $rows, string $tz): ?array
    {
        if (!$rows) {
            return null;
        }
        usort($rows, fn (array $a, array $b) => (int) $a['bucket'] <=> (int) $b['bucket']);

        return [
            'cpu' => self::average($rows, 'cpu'),
            'cpu_peak' => max(array_map(fn (array $row) => (float) $row['cpu_max'], $rows)),
            'memory' => (int) round(self::average($rows, 'memory')),
            'memory_peak' => max(array_map(fn (array $row) => (int) $row['memory_max'], $rows)),
            'disk' => (int) end($rows)['disk'],
            'disk_change' => self::diskChange($rows),
            'rx' => (int) array_sum(array_column($rows, 'rx')),
            'tx' => (int) array_sum(array_column($rows, 'tx')),
            'busiest' => self::busiestHour($rows, $tz),
        ];
    }

    /** Average of a field over all readings: each row counts as many times as it has readings. */
    public static function average(array $rows, string $field): float
    {
        $readings = $sum = 0;
        foreach ($rows as $row) {
            $readings += max(1, (int) $row['samples']);
            $sum += (float) $row[$field] * max(1, (int) $row['samples']);
        }

        return $readings ? $sum / $readings : 0.0;
    }

    /** Disk at the last row less disk at the first, rows oldest first. */
    public static function diskChange(array $rows): int
    {
        return $rows ? (int) end($rows)['disk'] - (int) reset($rows)['disk'] : 0;
    }

    /**
     * The hour of the day, in $tz, with the highest average CPU over the month; the earliest on a tie.
     *
     * @return ?array{hour: int, cpu: float}
     */
    public static function busiestHour(array $rows, string $tz): ?array
    {
        $zone = new DateTimeZone($tz);
        $byHour = [];
        foreach ($rows as $row) {
            $hour = (int) (new DateTimeImmutable('@' . (int) $row['bucket']))->setTimezone($zone)->format('G');
            $byHour[$hour][] = $row;
        }
        ksort($byHour);

        $busiest = null;
        foreach ($byHour as $hour => $hourRows) {
            $cpu = self::average($hourRows, 'cpu');
            if ($busiest === null || $cpu > $busiest['cpu']) {
                $busiest = ['hour' => $hour, 'cpu' => $cpu];
            }
        }

        return $busiest;
    }

    /** The report of one server for a Y-m month, from its readings per hour; null when it has none. */
    public static function forServer(int $serverId, string $month): ?array
    {
        $tz = (string) config('app.timezone');
        [$from, $to] = self::range($month, $tz);
        $rows = self::rows($from, $to)->where('server_id', $serverId)->get()->map(fn ($row) => (array) $row)->all();

        return self::summarise($rows, $tz);
    }

    /** Rows per hour that start in [$from, $to). */
    public static function rows(int $from, int $to): \Illuminate\Database\Query\Builder
    {
        return DB::table(Sampler::TABLE)
            ->where('step', max(array_keys(config('dutc-metrics.keep_hours'))))
            ->where('bucket', '>=', $from)
            ->where('bucket', '<', $to);
    }

    /** @return string[] the report as short lines, for the email and the preview */
    public static function lines(array $report): array
    {
        $change = $report['disk_change'];
        $busiest = $report['busiest'];

        return array_values(array_filter([
            'CPU: ' . Fleet::percent($report['cpu']) . ' on average, ' . Fleet::percent($report['cpu_peak']) . ' at peak.',
            'Memory: ' . Fleet::bytes($report['memory']) . ' on average, ' . Fleet::bytes($report['memory_peak']) . ' at peak.',
            'Disk: ' . Fleet::bytes($report['disk']) . ' at the end of the month, '
                . ($change === 0 ? 'no change.' : ($change > 0 ? 'up ' : 'down ') . Fleet::bytes(abs($change)) . '.'),
            'Network: ' . Fleet::bytes($report['rx']) . ' in, ' . Fleet::bytes($report['tx']) . ' out.',
            $busiest ? sprintf('Busiest hour: %02d:00 to %02d:00, with %s CPU on average.', $busiest['hour'], ($busiest['hour'] + 1) % 24, Fleet::percent($busiest['cpu'])) : null,
        ]));
    }

    public static function optedOut(int $userId): bool
    {
        return DB::table(self::OPTOUT)->where('user_id', $userId)->exists();
    }

    public static function setOptedOut(int $userId, bool $out): void
    {
        $out
            ? DB::table(self::OPTOUT)->insertOrIgnore(['user_id' => $userId, 'created_at' => now()])
            : DB::table(self::OPTOUT)->where('user_id', $userId)->delete();
    }
}
