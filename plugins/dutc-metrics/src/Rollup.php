<?php

namespace WindingDuke77\DutcMetrics;

/** The maths behind the samples, free of the database so tests/checks.php can run it. */
final class Rollup
{
    /** Range filter value => [label, seconds] */
    public const RANGES = ['1h' => ['1 hour', 3600], '24h' => ['24 hours', 86400], '7d' => ['7 days', 604800], '30d' => ['30 days', 2592000]];

    // More points than this make a chart slow without showing more.
    private const MAX_POINTS = 750;

    public static function seconds(?string $range): int
    {
        return (self::RANGES[$range] ?? self::RANGES['24h'])[1];
    }

    public static function bucket(int $time, int $step): int
    {
        return intdiv($time, $step) * $step;
    }

    /**
     * The finest step that is still kept for the whole range and draws at most MAX_POINTS, else the coarsest.
     *
     * @param  array<int, int>  $keepHours  step in seconds => hours kept
     */
    public static function stepFor(int $range, array $keepHours): int
    {
        ksort($keepHours);
        foreach ($keepHours as $step => $hours) {
            if ($hours * 3600 >= $range && $range / $step <= self::MAX_POINTS) {
                return $step;
            }
        }

        return array_key_last($keepHours);
    }

    /**
     * Adds one reading to a bucket row (null for a new bucket): average and peak CPU and memory, latest disk, summed traffic.
     *
     * @param  array<string, mixed>|null  $row
     * @param  array{cpu: float, memory: int, disk: int, rx: int, tx: int}  $reading
     * @return array{samples: int, cpu: float, cpu_max: float, memory: int, memory_max: int, disk: int, rx: int, tx: int}
     */
    public static function merge(?array $row, array $reading): array
    {
        $n = (int) ($row['samples'] ?? 0);

        return [
            'samples' => $n + 1,
            'cpu' => ((float) ($row['cpu'] ?? 0) * $n + $reading['cpu']) / ($n + 1),
            'cpu_max' => max((float) ($row['cpu_max'] ?? 0), $reading['cpu']),
            'memory' => (int) round(((int) ($row['memory'] ?? 0) * $n + $reading['memory']) / ($n + 1)),
            'memory_max' => max((int) ($row['memory_max'] ?? 0), $reading['memory']),
            'disk' => $reading['disk'],
            'rx' => (int) ($row['rx'] ?? 0) + $reading['rx'],
            'tx' => (int) ($row['tx'] ?? 0) + $reading['tx'],
        ];
    }

    /** Bytes since the last reading of a traffic counter. Wings counts from zero again when a server restarts. */
    public static function delta(?int $last, int $now): int
    {
        return $last === null ? 0 : ($now >= $last ? $now - $last : $now);
    }

    /** A node limit with its over-allocation, INF when unlimited (size 0 or over-allocation -1, as Pelican treats them). */
    public static function limit(int $size, int $overallocate): float
    {
        return $size > 0 && $overallocate >= 0 ? $size * (1 + $overallocate / 100) : INF;
    }

    /**
     * Each group's highest combined use: per bucket the rows of a group are added up, then the highest bucket is kept.
     *
     * @param  iterable<array{bucket: int|string, cpu: float|string, memory: int|string}>  $rows
     * @param  callable(array): array<string, string>  $groupsOf  row => [group key => label]
     * @return array<string, array{cpu: float, memory: int}>
     */
    public static function peaks(iterable $rows, callable $groupsOf): array
    {
        $sums = [];
        foreach ($rows as $row) {
            foreach (array_keys($groupsOf($row)) as $group) {
                $at = (int) $row['bucket'];
                $sums[$group]['cpu'][$at] = ($sums[$group]['cpu'][$at] ?? 0) + (float) $row['cpu'];
                $sums[$group]['memory'][$at] = ($sums[$group]['memory'][$at] ?? 0) + (int) $row['memory'];
            }
        }

        return array_map(fn (array $sum) => ['cpu' => max($sum['cpu']), 'memory' => max($sum['memory'])], $sums);
    }
}
