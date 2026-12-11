<?php

return [
    // Set in Admin, Plugins, DUTC Panel, Settings (written to .env). A part that is off is not shown and does nothing.
    'branding' => (bool) env('DUTC_PANEL_BRANDING', true),
    'theming' => (bool) env('DUTC_PANEL_THEMING', true),       // the admin's own CSS and JavaScript
    'sso' => (bool) env('DUTC_PANEL_SSO', true),
    'email_templates' => (bool) env('DUTC_PANEL_EMAIL_TEMPLATES', true),
    'email_log' => (bool) env('DUTC_PANEL_EMAIL_LOG', true),

    // Sign-in protection: lock an account for a while after this many wrong passwords in 15 minutes.
    'login_lock' => (bool) env('DUTC_PANEL_LOGIN_LOCK', true),
    'login_attempts' => (int) env('DUTC_PANEL_LOGIN_ATTEMPTS', 5),
    'login_lock_minutes' => (int) env('DUTC_PANEL_LOGIN_LOCK_MINUTES', 15),
    // E-mail a user who signs in from a browser not seen on their account in the last 90 days.
    'new_signin_email' => (bool) env('DUTC_PANEL_NEW_SIGNIN_EMAIL', true),

    // 2FA rules: who must turn on two-factor sign-in, off, admins or everyone, and the days each user gets to do it.
    'twofa_rule' => (string) env('DUTC_PANEL_2FA_RULE', 'off'),
    'twofa_grace_days' => (int) env('DUTC_PANEL_2FA_GRACE_DAYS', 14),

    // Branding, written by Admin, Branding. The name, logo and favicon also live in Pelican's own APP_NAME, APP_LOGO
    // and APP_FAVICON; uploaded files are kept as paths on the public disk, so the page can show and replace them.
    'logo_file' => env('WHITELABEL_LOGO_FILE'),
    'logo_dark_file' => env('WHITELABEL_LOGO_DARK_FILE'),
    'favicon_file' => env('WHITELABEL_FAVICON_FILE'),
    'logo_dark' => env('WHITELABEL_LOGO_DARK'),
    'logo_height' => env('WHITELABEL_LOGO_HEIGHT'),
    'primary' => env('WHITELABEL_PRIMARY'),
    'footer_text' => env('WHITELABEL_FOOTER_TEXT'),
    'footer_url' => env('WHITELABEL_FOOTER_URL'),
    'powered_by' => (bool) env('WHITELABEL_POWERED_BY', true),

    // The email log keeps this many days of entries.
    'email_log_days' => (int) env('DUTC_EMAIL_LOG_DAYS', 30),

    // A send with no delivery confirmation after this many minutes shows as failed.
    'email_confirm_minutes' => (int) env('DUTC_EMAIL_CONFIRM_MINUTES', 5),
];
