<?php

namespace WindingDuke77\DutcServers\Query;

/**
 * Minecraft Java's Server List Ping over TCP: a handshake and a status request, answered with JSON that holds
 * players.online. https://minecraft.wiki/w/Java_Edition_protocol/Server_List_Ping
 */
final class MinecraftPing
{
    public const TIMEOUT = 2.0;

    /** Any version gets a status answer; this is 1.21. */
    private const PROTOCOL = 767;

    /** Players online, or null when the server did not answer in time or the answer could not be read. */
    public static function players(string $host, int $port): ?int
    {
        $address = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? "[$host]" : $host;
        $socket = @stream_socket_client("tcp://$address:$port", $errno, $error, self::TIMEOUT);
        if ($socket === false) {
            return null;
        }

        try {
            $deadline = microtime(true) + self::TIMEOUT;
            if (stream_socket_sendto($socket, self::request($host, $port)) < 0) {
                return null;
            }

            $data = '';
            while (($left = $deadline - microtime(true)) > 0 && !feof($socket) && strlen($data) < 1048576) {
                stream_set_timeout($socket, 0, (int) ($left * 1000000));
                $chunk = fread($socket, 8192);
                if ($chunk === false || ($chunk === '' && stream_get_meta_data($socket)['timed_out'])) {
                    return null;
                }
                $data .= $chunk;
                if (($players = self::parse($data)) !== null) {
                    return $players;
                }
            }

            return null;
        } finally {
            fclose($socket);
        }
    }

    /** The handshake (next state: status) followed by the status request, each framed with its length. */
    public static function request(string $host, int $port): string
    {
        $handshake = "\x00" . self::varInt(self::PROTOCOL) . self::varInt(strlen($host)) . $host . pack('n', $port) . self::varInt(1);

        return self::varInt(strlen($handshake)) . $handshake . "\x01\x00";
    }

    /** players.online from a status answer, or null while it is incomplete or when it is not one. */
    public static function parse(string $data): ?int
    {
        $offset = 0;
        $length = self::readVarInt($data, $offset);
        if ($length === null || strlen($data) < $offset + $length) {
            return null;
        }

        $packet = substr($data, $offset, $length);
        $offset = 0;
        if (self::readVarInt($packet, $offset) !== 0 || ($size = self::readVarInt($packet, $offset)) === null) {
            return null;
        }

        $status = json_decode(substr($packet, $offset, $size), true);
        $online = is_array($status) ? ($status['players']['online'] ?? null) : null;

        return is_int($online) && $online >= 0 ? $online : null;
    }

    public static function varInt(int $value): string
    {
        $value &= 0xFFFFFFFF;
        $bytes = '';
        do {
            $byte = $value & 0x7F;
            $value >>= 7;
            $bytes .= chr($value ? $byte | 0x80 : $byte);
        } while ($value);

        return $bytes;
    }

    /** Reads a VarInt at $offset and moves past it; null when the data ends first or it is longer than 5 bytes. */
    public static function readVarInt(string $data, int &$offset): ?int
    {
        $value = 0;
        for ($shift = 0; $shift < 35; $shift += 7) {
            if ($offset >= strlen($data)) {
                return null;
            }
            $byte = ord($data[$offset++]);
            $value |= ($byte & 0x7F) << $shift;
            if (!($byte & 0x80)) {
                return $value;
            }
        }

        return null;
    }
}
