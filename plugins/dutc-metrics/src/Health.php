<?php

namespace WindingDuke77\DutcMetrics;

use App\Models\Node;
use Throwable;

/** Disk, memory, Wings version and certificate of a node, asked at most once every 5 minutes. */
final class Health
{
    /** Certificates with fewer days left than this are a warning. */
    public const WARN_DAYS = 14;

    /**
     * @return array{answering: bool, disk_used: int, disk_total: int, memory_used: int, memory_total: int, version: ?string, expires: ?int}
     */
    public static function of(Node $node): array
    {
        return cache()->remember("dutc-metrics.health.$node->id", 300, function () use ($node): array {
            // Pelican's own calls. statistics gives up after 1 second and returns zeros, so a node that is down costs little.
            $stats = $node->statistics();
            $answering = !empty($stats['memory_total']);

            return [
                'answering' => $answering,
                'disk_used' => (int) $stats['disk_used'],
                'disk_total' => (int) $stats['disk_total'],
                'memory_used' => (int) $stats['memory_used'],
                'memory_total' => (int) $stats['memory_total'],
                'version' => $answering ? ($node->systemInformation()['version'] ?? null) : null,
                // Read even when Wings does not answer: an expired certificate is a common reason.
                'expires' => $node->scheme === 'https' ? self::certificateExpiry($node->fqdn, (int) $node->daemon_connect) : null,
            ];
        });
    }

    /** Unix time the certificate on host:port runs out, or null when none could be read in 5 seconds. */
    public static function certificateExpiry(string $host, int $port): ?int
    {
        try {
            $name = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? "[$host]" : $host;
            $context = stream_context_create(['ssl' => ['capture_peer_cert' => true, 'verify_peer' => false, 'verify_peer_name' => false, 'peer_name' => $host]]);
            $socket = @stream_socket_client("ssl://$name:$port", $code, $message, 5, STREAM_CLIENT_CONNECT, $context);
            if (!$socket) {
                return null;
            }
            $certificate = stream_context_get_params($socket)['options']['ssl']['peer_certificate'] ?? null;
            fclose($socket);
            $parsed = $certificate ? openssl_x509_parse($certificate) : false;

            return isset($parsed['validTo_time_t']) ? (int) $parsed['validTo_time_t'] : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** Whole days left; below 0 once it has run out. */
    public static function days(int $expires, int $now): int
    {
        return (int) floor(($expires - $now) / 86400);
    }

    /** Filament colour for the days left. */
    public static function level(int $days): string
    {
        return match (true) {
            $days < 0 => 'danger',
            $days < self::WARN_DAYS => 'warning',
            default => 'success',
        };
    }

    /** @param  array<?string>  $versions */
    public static function newest(array $versions): ?string
    {
        $versions = array_values(array_filter($versions, fn ($version) => is_string($version) && $version !== ''));
        usort($versions, fn (string $a, string $b) => version_compare(ltrim($b, 'v'), ltrim($a, 'v')));

        return $versions[0] ?? null;
    }

    public static function behind(?string $version, ?string $newest): bool
    {
        return $version !== null && $newest !== null && version_compare(ltrim($version, 'v'), ltrim($newest, 'v')) < 0;
    }
}
