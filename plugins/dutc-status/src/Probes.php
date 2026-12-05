<?php

namespace WindingDuke77\DutcStatus;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/** The checks that go over the network. Each returns what it read, or throws when the thing is down. */
final class Probes
{
    /** A page answers with the expected code over a valid connection. */
    public static function http(string $url, int $expect = 200): void
    {
        $status = Http::withUserAgent('DUTC-Status')->withoutRedirecting()->connectTimeout(5)->timeout(10)->get($url)->status();
        if ($status !== $expect) {
            throw new RuntimeException("answered $status");
        }
    }

    /** A port answers, and greets with the given text when one is set. */
    public static function tcp(string $host, int $port, string $starts = ''): void
    {
        $socket = self::open($host, $port);
        try {
            if ($starts !== '' && !str_starts_with((string) fread($socket, 64), $starts)) {
                throw new RuntimeException('unexpected greeting');
            }
        } finally {
            fclose($socket);
        }
    }

    /**
     * Asks a Minecraft server how it is, as the game's server list does. Only the counts are kept. Anyone can run a
     * server here, so it gets five seconds in all and one megabyte, however slowly it answers.
     *
     * @return array{players: int, max: int}
     */
    public static function minecraft(string $host, int $port): array
    {
        $until = microtime(true) + 5;
        $socket = self::open($host, $port);
        try {
            $hello = self::varint(0) . self::varint(763) . self::varint(strlen($host)) . $host . pack('n', $port) . self::varint(1);
            stream_socket_sendto($socket, self::varint(strlen($hello)) . $hello . "\x01\x00");
            self::readVarint($socket, $until);
            self::readVarint($socket, $until);
            $length = self::readVarint($socket, $until);
            if ($length < 2 || $length > 1_048_576) {
                throw new RuntimeException('odd answer');
            }
            $players = json_decode(self::read($socket, $length, $until), true, 32, JSON_THROW_ON_ERROR)['players'] ?? [];

            return ['players' => max(0, (int) ($players['online'] ?? 0)), 'max' => max(0, (int) ($players['max'] ?? 0))];
        } finally {
            fclose($socket);
        }
    }

    /** Days until a certificate runs out, or null when there is none to read. */
    public static function certificateDays(string $host, int $port): ?int
    {
        try {
            $context = stream_context_create(['ssl' => ['capture_peer_cert' => true, 'verify_peer' => false, 'verify_peer_name' => false, 'peer_name' => $host]]);
            $socket = @stream_socket_client("ssl://$host:$port", $code, $message, 5, STREAM_CLIENT_CONNECT, $context);
            $certificate = $socket ? openssl_x509_parse(stream_context_get_params($socket)['options']['ssl']['peer_certificate'] ?? '') : false;

            return $certificate ? (int) floor(($certificate['validTo_time_t'] - time()) / 86400) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** Whether the panel itself has a network. Without one, everything else would wrongly read as down. */
    public static function online(): bool
    {
        foreach (['1.1.1.1', '8.8.8.8'] as $address) {
            if ($socket = @stream_socket_client("tcp://$address:443", $code, $message, 3)) {
                fclose($socket);

                return true;
            }
        }

        return false;
    }

    /** @return resource */
    private static function open(string $host, int $port)
    {
        $name = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? "[$host]" : $host;
        $socket = @stream_socket_client("tcp://$name:$port", $code, $message, 5) ?: throw new RuntimeException('no answer');
        stream_set_timeout($socket, 8);

        return $socket;
    }

    /** @param resource $socket */
    private static function read($socket, int $length, float $until): string
    {
        $data = '';
        while (strlen($data) < $length) {
            // Each wait is only for what is left of the time, so a byte now and then does not buy more of it.
            $left = (int) (($until - microtime(true)) * 1e6);
            if ($left <= 0) {
                throw new RuntimeException('too slow');
            }
            stream_set_timeout($socket, intdiv($left, 1_000_000), $left % 1_000_000);
            $piece = fread($socket, min(65536, $length - strlen($data)));
            if ($piece === false || $piece === '') {
                throw new RuntimeException('closed early');
            }
            $data .= $piece;
        }

        return $data;
    }

    private static function varint(int $number): string
    {
        $out = '';
        do {
            $byte = $number & 0x7F;
            $number >>= 7;
            $out .= chr($byte | ($number ? 0x80 : 0));
        } while ($number);

        return $out;
    }

    /** @param resource $socket */
    private static function readVarint($socket, float $until): int
    {
        $number = 0;
        for ($shift = 0; $shift < 35; $shift += 7) {
            $byte = ord(self::read($socket, 1, $until));
            $number |= ($byte & 0x7F) << $shift;
            if (!($byte & 0x80)) {
                return $number;
            }
        }

        throw new RuntimeException('odd answer');
    }
}
