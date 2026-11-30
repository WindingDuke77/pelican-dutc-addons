<?php

namespace WindingDuke77\DutcGames\Services;

/**
 * Looks for the usual signs of a Garry's Mod backdoor in Lua code. It reads text only and never runs it,
 * so it can be fooled by code hidden well enough; a finding is a place to look, not proof.
 */
final class LuaScanner
{
    private const RUN = '/\b(?:RunString|RunStringEx|CompileString)\s*\(/';

    private const DOWNLOAD = '/\bhttp\.(?:Fetch|Post)\s*\(|\bHTTP\s*\(/';

    // Encoded text: string.char, base64, or escaped bytes such as \x52 or \82.
    private const ENCODED = '/string\.char\s*\(|util\.Base64Decode|string\.reverse|\\\\x[0-9a-fA-F]{2}|\\\\\d{2,3}/';

    private const PER_FILE = 50;

    private string $netPattern = '';

    /**
     * @param  string[]  $netNames  net message names known from backdoors
     * @param  string[]  $strings  text known from backdoors and their panels
     */
    public function __construct(array $netNames = [], private array $strings = [])
    {
        $names = array_filter(array_map(fn ($name) => preg_quote((string) $name, '/'), $netNames));
        if ($names) {
            $this->netPattern = '/\b(?:util\.AddNetworkString|net\.Receive|net\.Start)\s*\(\s*["\'](' . implode('|', $names) . ')["\']/';
        }
    }

    /** @return array<int, array{line: int, severity: string, rule: string, code: string}> */
    public function scan(string $code): array
    {
        $downloads = (bool) preg_match(self::DOWNLOAD, $code);
        $findings = [];

        foreach (preg_split('/\r\n|\r|\n/', $code) ?: [] as $index => $line) {
            if ($hit = $this->check($line, $downloads)) {
                [$severity, $rule, $offset] = $hit;
                $findings[] = ['line' => $index + 1, 'severity' => $severity, 'rule' => $rule, 'code' => self::snippet($line, $offset)];

                if (count($findings) >= self::PER_FILE) {
                    break;
                }
            }
        }

        return $findings;
    }

    /** @return array{0: string, 1: string, 2: int}|null the worst match on this line */
    private function check(string $line, bool $fileDownloads): ?array
    {
        $at = fn (string $pattern, int $flags = 0) => preg_match($pattern . ($flags ? 'i' : ''), $line, $match, PREG_OFFSET_CAPTURE) ? $match[0][1] : null;
        $runs = $at(self::RUN);

        if ($runs !== null && $at(self::DOWNLOAD) !== null) {
            return ['high', 'Runs code downloaded from the internet', $runs];
        }
        if ($runs !== null && $at('/\bnet\.Read(?:String|Data)\s*\(/') !== null) {
            return ['high', 'Runs code sent in a net message, so any player can run code on the server', $runs];
        }
        if ($runs !== null && $at(self::ENCODED) !== null) {
            return ['high', 'Runs hidden (encoded) code', $runs];
        }
        if (($offset = $at('/_G\s*\[\s*(?:["\'](?:\\\\x[0-9a-fA-F]{2}|\\\\\d{1,3}|RunString|CompileString)|string\.char|util\.Base64Decode)/')) !== null) {
            return ['high', 'Calls a function through a hidden name', $offset];
        }
        if (($offset = $at('/rcon_password/', 1)) !== null) {
            return ['high', 'Reads or changes the RCON password', $offset];
        }
        if (($offset = $at('/SetUserGroup\s*\(\s*["\']superadmin["\']/')) !== null && $at('/STEAM_[0-5]:[01]:\d+|7656119\d{10}/') !== null) {
            return ['high', 'Gives superadmin to a Steam account written into the code', $offset];
        }
        if ($this->netPattern !== '' && preg_match($this->netPattern, $line, $match, PREG_OFFSET_CAPTURE)) {
            return ['high', "Uses a net message name known from backdoors ({$match[1][0]})", $match[0][1]];
        }
        foreach ($this->strings as $text) {
            if ($text !== '' && ($offset = stripos($line, (string) $text)) !== false) {
                return ['high', "Contains text from a known backdoor ({$text})", $offset];
            }
        }

        if (($offset = $at('/string\.char\s*\(\s*\d+(?:\s*,\s*\d+){9,}/')) !== null) {
            return ['medium', 'Hides text as character codes', $offset];
        }
        if (($offset = $at('/(?:\\\\x[0-9a-fA-F]{2}){8,}|(?:\\\\\d{1,3}){8,}/')) !== null) {
            return ['medium', 'Hides text as escaped bytes', $offset];
        }
        if ($runs !== null && $fileDownloads) {
            return ['medium', 'Runs code from a text string, and this file also downloads from the internet', $runs];
        }
        if (($offset = $at(self::DOWNLOAD)) !== null && $at('/game\.GetIPAddress\s*\(|GetConVarString\s*\(\s*["\']hostname/') !== null) {
            return ['medium', 'Sends the server\'s address or name to a website', $offset];
        }

        if ($runs !== null) {
            return ['low', 'Runs code from a text string', $runs];
        }
        if (strlen($line) > 4000) {
            return ['low', 'Very long line, which is how packed or hidden code often looks', 0];
        }

        return null;
    }

    private static function snippet(string $line, int $offset): string
    {
        $start = strlen($line) <= 200 ? 0 : max(0, $offset - 40);
        $text = trim(substr($line, $start, 200));

        return ($start > 0 ? '... ' : '') . mb_scrub($text, 'UTF-8');
    }

    /**
     * The Lua files inside a Garry's Mod addon pack (.gma), by their path in the pack. Packs that are
     * compressed, cut short or not packs at all give [].
     *
     * @return array<string, string>
     */
    public static function gmaLuaFiles(string $data): array
    {
        [$entries, $pos] = self::gmaEntries($data) ?? [[], 0];
        $length = strlen($data);

        $files = [];
        foreach ($entries as [$name, $size]) {
            if ($size < 0 || $pos + $size > $length) {
                break;
            }
            if (str_ends_with(strtolower($name), '.lua')) {
                $files[$name] = substr($data, $pos, $size);
            }
            $pos += $size;
        }

        return $files;
    }

    /** True when every file the pack lists is really there (an unpacked download was not cut short). */
    public static function gmaComplete(string $data): bool
    {
        [$entries, $pos] = self::gmaEntries($data) ?? [null, 0];

        return $entries !== null && $pos + array_sum(array_column($entries, 1)) <= strlen($data);
    }

    /** @return array{0: array<int, array{0: string, 1: int}>, 1: int}|null the file list and where the files start */
    private static function gmaEntries(string $data): ?array
    {
        $length = strlen($data);
        if ($length < 22 || !str_starts_with($data, 'GMAD')) {
            return null;
        }

        $version = ord($data[4]);
        $pos = 21; // magic, version, Steam id, timestamp
        $read = function () use (&$pos, $data): ?string {
            $end = strpos($data, "\0", $pos);
            if ($end === false) {
                return null;
            }
            $text = substr($data, $pos, $end - $pos);
            $pos = $end + 1;

            return $text;
        };

        if ($version > 1) {
            do {
                $required = $read();
            } while ($required !== null && $required !== '');
        }
        if ($read() === null || $read() === null || $read() === null) { // name, description, author
            return null;
        }
        $pos += 4; // addon version

        $entries = [];
        while (true) {
            if ($pos + 4 > $length) {
                return null;
            }
            $number = unpack('V', $data, $pos)[1];
            $pos += 4;
            if ($number === 0) {
                return [$entries, $pos];
            }
            $name = $read();
            if ($name === null || $pos + 12 > $length) {
                return null;
            }
            $entries[] = [$name, unpack('P', $data, $pos)[1]];
            $pos += 12; // size (8) and CRC (4)
        }
    }
}
