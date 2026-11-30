<?php

namespace WindingDuke77\DutcServers\Backups;

use App\Exceptions\DisplayException;
use Closure;
use Generator;

/**
 * Reads a .tar.gz while it downloads, one entry at a time, so a backup is never held in memory or written to disk.
 * Understands the ustar, pax and GNU long name headers that Wings (Go's archive/tar) and GNU tar write.
 */
final class TarReader
{
    private const BROKEN = 'This backup is not a readable tar.gz archive.';

    private mixed $inflate;

    private string $buffer = '';

    private int $offset = 0;

    private bool $ended = false;

    /** Bytes of the current entry's contents not read yet. */
    private int $left = 0;

    /** @param  Closure(): string  $source  the next compressed bytes, '' at the end; small reads keep memory low, as a chunk of zeros inflates a thousand times */
    public function __construct(private readonly Closure $source)
    {
        $this->inflate = inflate_init(ZLIB_ENCODING_GZIP);
    }

    /**
     * Read an entry's contents with data() before asking for the next one; anything left unread is skipped.
     *
     * @return Generator<int, array{path: string, type: 'file'|'dir'|'other', size: int, mtime: int}>
     */
    public function entries(): Generator
    {
        $pax = [];
        $longName = null;

        while (true) {
            $header = $this->read(512);
            if (trim($header, "\0") === '') {
                return; // the end blocks, or an archive that simply stops between entries
            }

            $size = self::number(substr($header, 124, 12));
            if (strlen($header) < 512 || $size < 0 || self::number(substr($header, 148, 8)) !== self::checksum($header)) {
                throw new DisplayException(self::BROKEN);
            }

            $type = $header[156];
            if (in_array($type, ['x', 'g', 'L', 'K'], true)) {
                if ($size > 1048576) {
                    throw new DisplayException(self::BROKEN);
                }

                $data = $this->exactly($size);
                $this->skip(self::padding($size));
                if ($type === 'x') {
                    $pax = self::pax($data);
                } elseif ($type === 'L') {
                    $longName = rtrim($data, "\0");
                }

                continue;
            }

            $path = rtrim(substr($header, 0, 100), "\0");
            // Only POSIX ustar has a prefix there; GNU keeps other fields in that space.
            $prefix = rtrim(substr($header, 345, 155), "\0");
            if (substr($header, 257, 6) === "ustar\0" && $prefix !== '') {
                $path = "$prefix/$path";
            }
            $path = $pax['path'] ?? $longName ?? $path;
            $size = isset($pax['size']) ? (int) $pax['size'] : $size;
            $isFile = in_array($type, ['0', "\0", '7'], true);

            $entry = [
                'path' => $path,
                'type' => $type === '5' || ($isFile && str_ends_with($path, '/')) ? 'dir' : ($isFile ? 'file' : 'other'),
                'size' => $size,
                'mtime' => isset($pax['mtime']) ? (int) $pax['mtime'] : max(0, self::number(substr($header, 136, 12))),
            ];
            $pax = [];
            $longName = null;

            $this->left = $size;
            yield $entry;
            $this->skip($this->left + self::padding($size));
            $this->left = 0;
        }
    }

    /** The next part of the current entry's contents, '' once it has all been read. */
    public function data(int $max = 1048576): string
    {
        $chunk = $this->exactly(min($max, $this->left));
        $this->left -= strlen($chunk);

        return $chunk;
    }

    /** A header number: octal text, or base-256 when the top bit is set (Go and GNU tar use it from 8 GiB). -1 if neither. */
    public static function number(string $field): int
    {
        if ($field !== '' && (ord($field[0]) & 0x80)) {
            $value = ord($field[0]) & 0x7f;
            for ($i = 1; $i < strlen($field); $i++) {
                $value = $value * 256 + ord($field[$i]);
            }

            return $value;
        }

        $digits = trim($field, " \0");

        return preg_match('/^[0-7]*$/', $digits) ? (int) octdec($digits === '' ? '0' : $digits) : -1;
    }

    private static function checksum(string $header): int
    {
        return array_sum(unpack('C*', substr($header, 0, 148) . '        ' . substr($header, 156)));
    }

    private static function padding(int $size): int
    {
        return (512 - $size % 512) % 512;
    }

    /**
     * Pax records are "<length> <key>=<value>\n", the length counting the whole record.
     *
     * @return array<string, string>
     */
    private static function pax(string $data): array
    {
        $records = [];
        for ($at = 0; preg_match('/\G(\d+) ([^=\n]*)=/', $data, $match, 0, $at) && (int) $match[1] > strlen($match[0]); $at += (int) $match[1]) {
            $records[$match[2]] = substr($data, $at + strlen($match[0]), (int) $match[1] - strlen($match[0]) - 1);
        }

        return $records;
    }

    private function exactly(int $length): string
    {
        $data = $this->read($length);
        if (strlen($data) < $length) {
            throw new DisplayException('The backup archive ends too early. It may be damaged.');
        }

        return $data;
    }

    private function skip(int $length): void
    {
        while ($length > 0) {
            $length -= strlen($this->exactly(min($length, 1048576)));
        }
    }

    /** Up to $length bytes of the tar stream, fewer only at its end. */
    private function read(int $length): string
    {
        while (strlen($this->buffer) - $this->offset < $length && !$this->ended) {
            $compressed = ($this->source)();
            $out = @inflate_add($this->inflate, $compressed, $compressed === '' ? ZLIB_FINISH : ZLIB_SYNC_FLUSH);
            if ($out === false) {
                throw new DisplayException(self::BROKEN);
            }

            $this->ended = $compressed === '' || inflate_get_status($this->inflate) === ZLIB_STREAM_END;
            $this->buffer = substr($this->buffer, $this->offset) . $out;
            $this->offset = 0;
        }

        $data = substr($this->buffer, $this->offset, $length);
        $this->offset += strlen($data);

        return $data;
    }
}
