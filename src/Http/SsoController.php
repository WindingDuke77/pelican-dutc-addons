<?php

namespace WindingDuke77\DutcPanel\Http;

use App\Facades\Activity;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use WindingDuke77\DutcPanel\Models\Setting;
use WindingDuke77\DutcPanel\Models\SsoToken;

/**
 * Single sign-on for billing systems such as WHMCS: the billing system asks the API for a sign-in link for one of
 * its clients and sends the client's browser there. Each link works once, for a short time.
 */
class SsoController
{
    public function issue(SsoRequest $request): JsonResponse
    {
        abort_unless(Setting::enabled('sso_enabled'), 404);

        $user = User::query()
            ->when($request->filled('user'), fn ($q) => $q->whereKey((int) $request->input('user')))
            ->when($request->filled('email'), fn ($q) => $q->where('email', $request->input('email')))
            ->when($request->filled('external_id'), fn ($q) => $q->where('external_id', $request->input('external_id')))
            ->first();

        abort_unless($user, 404, 'No such user.');
        abort_if($user->isAdmin() && !Setting::enabled('sso_admins'), 403, 'Single sign-on into admin accounts is turned off.');

        $token = Str::random(64);
        $ttl = max(10, min(600, (int) Setting::get('sso_ttl', '60')));
        SsoToken::query()->create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $token),
            'redirect' => $request->input('redirect'),
            'expires_at' => now()->addSeconds($ttl),
        ]);

        return new JsonResponse(['url' => route('dutc-panel.sso', $token), 'expires_in' => $ttl]);
    }

    public function login(Request $request, string $token): RedirectResponse
    {
        abort_unless(Setting::enabled('sso_enabled'), 404);

        // Mark it used in the same statement that finds it, so two clicks cannot both sign in.
        $hash = hash('sha256', $token);
        $claimed = SsoToken::query()->where('token_hash', $hash)->whereNull('used_at')->where('expires_at', '>', now())->update(['used_at' => now()]);
        $sso = $claimed ? SsoToken::query()->with('user')->where('token_hash', $hash)->first() : null;

        if (!$sso?->user || ($sso->user->isAdmin() && !Setting::enabled('sso_admins'))) {
            return redirect('/')->with('error', 'That sign-in link has expired. Sign in again from your billing area.');
        }

        Auth::guard('web')->login($sso->user);
        $request->session()->regenerate();
        Activity::event('auth:sso')->actor($sso->user)->subject($sso->user)->log();

        return redirect($sso->redirect ?: '/');
    }
}
