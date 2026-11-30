<?php

namespace WindingDuke77\DutcNetwork\Services;

use App\Models\Allocation;

final class Ports
{
    /** host:port, with an IPv6 address in brackets. */
    public static function address(string $host, int $port): string
    {
        return (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? "[$host]" : $host) . ":$port";
    }

    /** Where an allocation is reached from elsewhere: one bound to every interface is reached at its node's FQDN. */
    public static function ofAllocation(Allocation $allocation): string
    {
        $host = in_array($allocation->ip, ['0.0.0.0', '::'], true) ? $allocation->node->fqdn : $allocation->ip;

        return self::address($host, $allocation->port);
    }

    /**
     * Which addresses accept a TCP connection within $timeout seconds. All connections in a batch are opened at once,
     * so a hundred filtered ports take one timeout, not a hundred.
     *
     * @param  array<array-key, string>  $addresses  host:port
     * @return array<array-key, bool>
     */
    public static function openTcp(array $addresses, float $timeout = 2.0): array
    {
        $open = array_map(fn () => false, $addresses);

        // stream_select cannot watch more than 1024 sockets.
        foreach (array_chunk($addresses, 200, true) as $batch) {
            $pending = [];
            foreach ($batch as $key => $address) {
                $socket = @stream_socket_client("tcp://$address", $errno, $error, $timeout, STREAM_CLIENT_CONNECT | STREAM_CLIENT_ASYNC_CONNECT);
                if ($socket) {
                    $pending[$key] = $socket;
                }
            }

            $deadline = microtime(true) + $timeout;
            while ($pending && ($left = $deadline - microtime(true)) > 0) {
                $read = $except = null;
                $write = $pending;
                if (!@stream_select($read, $write, $except, (int) $left, (int) (($left - (int) $left) * 1_000_000))) {
                    break;
                }

                foreach ($write as $socket) {
                    $key = array_search($socket, $pending, true);
                    // A refused connection turns writable too; only a connected socket has a peer.
                    $open[$key] = stream_socket_get_name($socket, true) !== false;
                    fclose($socket);
                    unset($pending[$key]);
                }
            }

            array_map('fclose', $pending);
        }

        return $open;
    }
}
