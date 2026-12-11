<?php

namespace WindingDuke77\DutcServers\Query;

/**
 * Valve's A2S_INFO over UDP, which Source games and Rust answer. Newer servers first reply with a challenge that
 * must be sent back with the request. https://developer.valvesoftware.com/wiki/Server_queries#A2S_INFO
 */
final class SourceQuery
{
    public const TIMEOUT = 2.0;

    /** Players online (bots left out), or null when the server did not answer in time or the answer could not be read. */
    public static function players(string $host, int $port): ?int
    {
        $address = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? "[$host]" : $host;
        $socket = @stream_socket_client("udp://$address:$port", $errno, $error, self::TIMEOUT);
        if ($socket === false) {
            return null;
        }

        try {
            $deadline = microtime(true) + self::TIMEOUT;
            $challenge = '';
            // The first answer may be a challenge; a server that keeps sending challenges is given up on.
            for ($round = 0; $round < 3; $round++) {
                $left = $deadline - microtime(true);
                if ($left <= 0 || stream_socket_sendto($socket, self::request($challenge)) < 0) {
                    return null;
                }
                stream_set_timeout($socket, 0, (int) ($left * 1000000));
                $answer = self::parse((string) fread($socket, 4096));
                if (isset($answer['players'])) {
                    return $answer['players'];
                }
                if (!isset($answer['challenge'])) {
                    return null;
                }
                $challenge = $answer['challenge'];
            }

            return null;
        } finally {
            fclose($socket);
        }
    }

    /** The A2S_INFO request, with the 4 challenge bytes from an earlier answer when there was one. */
    public static function request(string $challenge = ''): string
    {
        return "\xFF\xFF\xFF\xFFTSource Engine Query\x00" . $challenge;
    }

    /** @return ?array{challenge?: string, players?: int} a challenge to send back, the players, or null for anything else */
    public static function parse(string $packet): ?array
    {
        if (strlen($packet) < 5 || !str_starts_with($packet, "\xFF\xFF\xFF\xFF")) {
            return null;
        }

        if ($packet[4] === 'A') {
            return strlen($packet) >= 9 ? ['challenge' => substr($packet, 5, 4)] : null;
        }
        if ($packet[4] !== 'I' || strlen($packet) < 7) {
            return null;
        }

        // After the header, type and protocol bytes: name, map, folder and game, each ending in a zero byte.
        $offset = 6;
        for ($field = 0; $field < 4; $field++) {
            $end = strpos($packet, "\0", $offset);
            if ($end === false) {
                return null;
            }
            $offset = $end + 1;
        }

        // Then the app id (2 bytes), players, max players and bots.
        if (strlen($packet) < $offset + 5) {
            return null;
        }

        return ['players' => max(0, ord($packet[$offset + 2]) - ord($packet[$offset + 4]))];
    }
}
