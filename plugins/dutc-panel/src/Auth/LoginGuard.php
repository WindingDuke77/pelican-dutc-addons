<?php

namespace WindingDuke77\DutcPanel\Auth;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Validated;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use WindingDuke77\DutcPanel\Notifications\NewSignIn;

/** Locks an account after too many wrong passwords, and e-mails a user who signs in from a new browser. */
class LoginGuard
{
    /** Failed sign-ins are counted over this many seconds. */
    private const WINDOW = 900;

    public static function failed(Failed $event): void
    {
        $id = $event->user?->getAuthIdentifier();
        if ($id === null || !config('dutc-panel.login_lock') || Cache::has(self::lockKey($id))) {
            return;
        }

        RateLimiter::hit(self::failKey($id), self::WINDOW);
        if (RateLimiter::attempts(self::failKey($id)) >= (int) config('dutc-panel.login_attempts', 5)) {
            $minutes = (int) config('dutc-panel.login_lock_minutes', 15);
            Cache::put(self::lockKey($id), now()->addMinutes($minutes)->getTimestamp(), now()->addMinutes($minutes));
            RateLimiter::clear(self::failKey($id));
        }
    }

    /** Runs once the password is known to be right, so only the account's owner ever sees that it is locked. */
    public static function validated(Validated $event): void
    {
        $until = config('dutc-panel.login_lock') ? Cache::get(self::lockKey($event->user->getAuthIdentifier())) : null;
        if ($until) {
            $minutes = max(1, (int) ceil(($until - time()) / 60));

            throw ValidationException::withMessages([
                'data.login' => "Too many failed sign-ins. Try again in $minutes " . Str::plural('minute', $minutes) . '.',
            ]);
        }
    }

    public static function login(Login $event): void
    {
        $user = $event->user;
        RateLimiter::clear(self::failKey($user->getAuthIdentifier()));

        if (!config('dutc-panel.new_signin_email') || !$user instanceof User || !$user->email) {
            return;
        }

        $device = self::device((string) request()->userAgent());
        // Pelican logs this sign-in too, so the last half minute is left out.
        $seen = ActivityLog::query()
            ->where('event', 'auth:success')
            ->whereHas('subjects', fn ($query) => $query->where('subject_type', $user->getMorphClass())->where('subject_id', $user->id))
            ->whereBetween('timestamp', [now()->subDays(90), now()->subSeconds(30)])
            ->latest('timestamp')
            ->limit(200)
            ->get(['id', 'properties'])
            ->map(fn (ActivityLog $log) => self::device((string) ($log->properties['useragent'] ?? '')))
            ->all();

        if (self::isNewDevice($seen, $device)) {
            $user->notify(new NewSignIn($device, request()->ip(), now()->timezone($user->timezone ?: 'UTC')->format('j M Y, H:i T')));
        }
    }

    /** New when it is not among the devices seen before. A first sign-in has nothing to compare with, so it is not. */
    public static function isNewDevice(array $seen, string $device): bool
    {
        return $seen !== [] && !in_array($device, $seen, true);
    }

    /** "Chrome on Windows": browser and system only, so a browser update is not a new device. */
    public static function device(string $userAgent): string
    {
        $browser = match (true) {
            str_contains($userAgent, 'Edg/') => 'Edge',
            str_contains($userAgent, 'OPR/'), str_contains($userAgent, 'Opera') => 'Opera',
            str_contains($userAgent, 'Firefox/') => 'Firefox',
            str_contains($userAgent, 'Chrome/'), str_contains($userAgent, 'CriOS/') => 'Chrome',
            str_contains($userAgent, 'Safari/') => 'Safari',
            default => 'an unknown browser',
        };
        $system = match (true) {
            str_contains($userAgent, 'Windows') => 'Windows',
            str_contains($userAgent, 'iPhone'), str_contains($userAgent, 'iPad') => 'iOS',
            str_contains($userAgent, 'Android') => 'Android',
            str_contains($userAgent, 'Mac OS X') => 'macOS',
            str_contains($userAgent, 'CrOS') => 'ChromeOS',
            str_contains($userAgent, 'Linux') => 'Linux',
            default => 'an unknown system',
        };

        return "$browser on $system";
    }

    // Per account and address: wrong passwords from one address cannot lock the owner out from another.
    private static function failKey(mixed $id): string
    {
        return "dutc-panel.login-fails.$id." . request()->ip();
    }

    private static function lockKey(mixed $id): string
    {
        return "dutc-panel.login-locked.$id." . request()->ip();
    }
}
