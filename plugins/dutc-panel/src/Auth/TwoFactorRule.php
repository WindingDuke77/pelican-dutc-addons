<?php

namespace WindingDuke77\DutcPanel\Auth;

use App\Filament\Pages\Auth\EditProfile;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use WindingDuke77\DutcPanel\Models\TwoFactorGrace;
use WindingDuke77\DutcPanel\Notifications\TwoFactorReminder;

/**
 * 2FA rules: a gentler rollout on top of Pelican's own "2FA required". Each user gets a grace period with a banner and
 * reminder e-mails, then can only reach their profile until two-factor sign-in is on. A group that Pelican's own
 * setting already covers is left to Pelican. Added to every panel's auth middleware, so the API is never touched.
 */
class TwoFactorRule
{
    /** The request attribute the banner reads: days left, 0 once the grace period is over. */
    private const DAYS = 'dutc-panel.2fa-days';

    public function handle(Request $request, Closure $next): mixed
    {
        $user = $request->user();
        $days = $user instanceof User ? self::daysLeftFor($user) : null;
        if ($days === null) {
            return $next($request);
        }

        $request->attributes->set(self::DAYS, $days);

        // As in Pelican's own check: sign-in, sign-out and the profile, where 2FA is turned on, always open.
        if ($days > 0 || $request->routeIs('*auth.*')) {
            return $next($request);
        }

        abort_if($request->isJson(), 403, 'Two-factor sign-in must be turned on for this account.');

        return redirect(self::profileUrl());
    }

    public static function rule(): string
    {
        $rule = config('dutc-panel.twofa_rule');

        return in_array($rule, ['admins', 'everyone'], true) ? $rule : 'off';
    }

    public static function graceDays(): int
    {
        return max(1, min(90, (int) config('dutc-panel.twofa_grace_days', 14)));
    }

    public static function profileUrl(): string
    {
        return EditProfile::getUrl(['tab' => '2fa::data::tab'], panel: 'app');
    }

    /** Pelican's own test, from its RequireTwoFactorAuthentication: an authenticator app or e-mail codes. */
    public static function hasTwoFactor(User $user): bool
    {
        return $user->hasEmailAuthentication() || filled($user->getAppAuthenticationSecret());
    }

    public static function appliesTo(User $user): bool
    {
        return self::rule() !== 'off' && self::applies(self::rule(), (int) config('panel.auth.2fa_required'), $user->isAdmin());
    }

    /** Ours covers the user, and Pelican's own setting does not: Pelican locks those users out itself. */
    public static function applies(string $rule, int $pelicanLevel, bool $isAdmin): bool
    {
        $ours = $rule === 'everyone' || ($rule === 'admins' && $isAdmin);
        // Pelican's values: 0 nobody, 1 admins, anything else everyone. Plain numbers, as newer Pelican builds
        // dropped the LEVEL_ALL constant.
        $pelicans = $pelicanLevel !== 0 && ($pelicanLevel !== 1 || $isAdmin);

        return $ours && !$pelicans;
    }

    /** Whole days left, counting a part day as one. 0 once the grace period is over. */
    public static function daysLeft(int $startsAt, int $graceDays, int $now): int
    {
        return max(0, (int) ceil(($startsAt + $graceDays * 86400 - $now) / 86400));
    }

    /** The reminder to send now, 7 or 1, or null. Each is sent once; a short grace period skips straight to the 1. */
    public static function reminderDue(int $daysLeft, ?int $reminded): ?int
    {
        return match (true) {
            $daysLeft <= 0 => null,
            $daysLeft <= 1 => $reminded === null || $reminded > 1 ? 1 : null,
            $daysLeft <= 7 => $reminded === null ? 7 : null,
            default => null,
        };
    }

    /** Days left for this user, or null when the rule does not apply or 2FA is on. Starts their grace period. */
    public static function daysLeftFor(User $user): ?int
    {
        if (self::hasTwoFactor($user) || !self::appliesTo($user)) {
            return null;
        }

        return self::daysLeft(self::grace($user)->starts_at->getTimestamp(), self::graceDays(), time());
    }

    private static function grace(User $user): TwoFactorGrace
    {
        return TwoFactorGrace::query()->firstOrCreate(['user_id' => $user->id], ['starts_at' => now()]);
    }

    /** The daily run: starts grace periods, sends reminders and forgets users the rule no longer covers. */
    public static function daily(): void
    {
        if (self::rule() === 'off') {
            TwoFactorGrace::query()->delete();

            return;
        }

        User::query()
            // Admins all have a role. Users with a start date are checked too, so one who lost theirs is forgotten.
            ->when(self::rule() === 'admins', fn ($query) => $query->where(fn ($query) => $query->has('roles')->orWhereIn('id', TwoFactorGrace::query()->select('user_id'))))
            ->with('roles')
            ->chunkById(200, function ($users): void {
                foreach ($users as $user) {
                    if (!self::appliesTo($user)) {
                        TwoFactorGrace::query()->whereKey($user->id)->delete();

                        continue;
                    }
                    if (self::hasTwoFactor($user)) {
                        continue;
                    }

                    $grace = self::grace($user);
                    $days = self::daysLeft($grace->starts_at->getTimestamp(), self::graceDays(), time());
                    $due = self::reminderDue($days, $grace->reminded);
                    if ($due !== null && $user->email) {
                        $grace->update(['reminded' => $due]);
                        $user->notify(new TwoFactorReminder($days));
                    }
                }
            });
    }

    /** The banner at the top of every panel page, from what the middleware found on this page load. */
    public static function banner(): string
    {
        $days = request()->attributes->get(self::DAYS);

        return $days === null ? '' : view('dutc-panel::two-factor-banner', ['days' => $days, 'url' => self::profileUrl()])->render();
    }
}
