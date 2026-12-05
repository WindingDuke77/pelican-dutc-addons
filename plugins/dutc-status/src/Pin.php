<?php

namespace WindingDuke77\DutcStatus;

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use WindingDuke77\DutcStatus\Models\Page;

/** The PIN of a status page: kept as a hash, entered once per device, with a limit on wrong tries. */
final class Pin
{
    /** The longest a browser keeps a cookie. Every visit starts it again. */
    public const DAYS = 400;

    private const WAIT = 900;

    /** Why a PIN cannot be used, or null. */
    public static function error(string $pin): ?string
    {
        return match (true) {
            !preg_match('/^[0-9]{6,12}$/D', $pin) => 'Use 6 to 12 digits.',
            count(array_unique(str_split($pin))) === 1, str_contains('01234567890123', $pin), str_contains('98765432109876', $pin) => 'That PIN is too easy to guess.',
            default => null,
        };
    }

    /** The main page keeps the name 1.0.0 used, so devices stay unlocked. */
    public static function cookie(Page $page): string
    {
        return $page->isMain() ? 'dutc_status' : "dutc_status_{$page->slug}";
    }

    /** What an unlocked device keeps. Laravel encrypts and signs the cookie. */
    public static function token(Page $page, ?int $now = null): ?string
    {
        return $page->pin === null ? null : json_encode(['at' => $now ?? time(), 'pin' => hash('sha256', $page->pin)]);
    }

    /** When the device was unlocked or last seen, or null when it is locked. */
    public static function unlockedAt(Page $page, mixed $cookie, ?int $now = null): ?int
    {
        $data = is_string($cookie) ? json_decode($cookie, true) : null;
        if ($page->pin === null || !is_int($data['at'] ?? null) || !is_string($data['pin'] ?? null) || !hash_equals(hash('sha256', $page->pin), $data['pin'])) {
            return null;
        }

        $age = ($now ?? time()) - $data['at'];

        return $age >= -60 && $age < self::DAYS * 86400 ? $data['at'] : null;
    }

    /** True or false, or the seconds to wait: 5 wrong tries each, or 30 from everyone, in 15 minutes, on each page. */
    public static function attempt(Page $page, string $pin, string $who): bool|int
    {
        // Counted before the PIN is looked at, so many tries sent at once cannot slip through together.
        [$one, $all] = ["dutc-status:{$page->id}:$who", "dutc-status:{$page->id}:everyone"];
        foreach ([$one => 5, $all => 30] as $key => $limit) {
            if (RateLimiter::hit($key, self::WAIT) > $limit) {
                return max(1, RateLimiter::availableIn($key));
            }
        }

        if ($page->pin === null || !Hash::check($pin, $page->pin)) {
            return false;
        }

        RateLimiter::clear($one);
        RateLimiter::decrement($all, self::WAIT);

        return true;
    }
}
