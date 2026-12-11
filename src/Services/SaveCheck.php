<?php

namespace WindingDuke77\DutcFiles\Services;

use JsonException;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/** Check before save: whether a .json, .yml or .yaml file in the editor still parses. */
class SaveCheck
{
    private const STRING = '"(?:[^"\\\\\x00-\x1f]|\\\\(?:["\\\\\/bfnrt]|u[0-9a-fA-F]{4}))*"';

    /** What is wrong, with the line when known; null when it parses, is empty or is another kind of file. */
    public static function problem(string $path, string $content): ?string
    {
        $type = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (trim($content) === '' || !in_array($type, ['json', 'yml', 'yaml'], true)) {
            return null;
        }

        try {
            // Custom tags such as !secret or !include are valid YAML that some games and tools read.
            $type === 'json' ? json_decode($content, flags: JSON_THROW_ON_ERROR) : Yaml::parse($content, Yaml::PARSE_CUSTOM_TAGS);
        } catch (ParseException $exception) {
            return $exception->getMessage(); // Symfony adds the line and the text near it.
        } catch (JsonException $exception) {
            // Too deep is not worth locating, and locating it would recurse that deep.
            $line = $exception->getCode() === JSON_ERROR_DEPTH ? null : self::jsonErrorLine($content);

            // PHP's own words ("Syntax error", "State mismatch") mean little to a player, so one plain sentence.
            return 'The JSON is not valid' . ($line ? " at line $line" : '') . '.';
        }

        return null;
    }

    /** PHP's JSON errors have no position, so a small parser finds the first place that is not valid JSON. */
    private static function jsonErrorLine(string $json): ?int
    {
        $at = 0;
        $space = function () use ($json, &$at): void {
            $at += strspn($json, " \t\r\n", $at);
        };
        $take = function (string $pattern) use ($json, &$at): bool {
            if (!preg_match('/\G(?:' . $pattern . ')/', $json, $match, 0, $at)) {
                return false;
            }
            $at += strlen($match[0]);

            return true;
        };
        $value = function () use (&$value, $json, &$at, $space, $take): bool {
            $space();
            $open = $json[$at] ?? '';
            if ($open !== '{' && $open !== '[') {
                return $take(self::STRING . '|-?(?:0|[1-9]\d*)(?:\.\d+)?(?:[eE][+-]?\d+)?|true|false|null');
            }
            $close = $open === '{' ? '}' : ']';
            $at++;
            $space();
            if (($json[$at] ?? '') === $close) {
                $at++;

                return true;
            }
            do {
                $space();
                if ($open === '{') {
                    if (!$take(self::STRING)) {
                        return false;
                    }
                    $space();
                    if (!$take(':')) {
                        return false;
                    }
                }
                if (!$value()) {
                    return false;
                }
                $space();
            } while ($take(','));

            return $take(preg_quote($close, '/'));
        };

        $valid = $value();
        $space();
        if ($valid && $at >= strlen($json)) {
            return null; // the mistake is one this parser does not see, such as text that is not UTF-8
        }

        return substr_count($json, "\n", 0, min($at, strlen($json))) + 1;
    }
}
