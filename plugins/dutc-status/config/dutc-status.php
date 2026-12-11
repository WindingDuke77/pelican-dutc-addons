<?php

// Set in Admin, Plugins, DUTC Status, Settings (written to .env). A page's PIN, look and domain are kept with the page,
// in Admin, Status Pages.
return [
    // The panel's own page at /status.
    'main' => (bool) env('DUTC_STATUS_MAIN', true),
    // Where the DNS records of a page's own domain point. Empty is the panel's own address.
    'target' => strtolower((string) env('DUTC_STATUS_TARGET', '')),

    // People's own pages. Admin, Users, Status pages changes them for one person.
    'who' => env('DUTC_STATUS_WHO', 'nobody'),
    'roles' => array_values(array_filter(array_map('intval', explode(',', (string) env('DUTC_STATUS_ROLES', ''))))),
    'pages' => (int) env('DUTC_STATUS_PAGES', 1),
    'servers' => (int) env('DUTC_STATUS_SERVERS', 25),
    'force_pin' => (bool) env('DUTC_STATUS_FORCE_PIN', false),
    // A domain of their own, proven with a TXT record.
    'own_domains' => (bool) env('DUTC_STATUS_OWN_DOMAINS', true),

    // Extras, each with its own switch.
    'alerts' => (bool) env('DUTC_STATUS_ALERTS', true),
    'posts' => (bool) env('DUTC_STATUS_POSTS', true),
    'player_counter' => (bool) env('DUTC_STATUS_PLAYER_COUNTER', true),
    'feeds' => (bool) env('DUTC_STATUS_FEEDS', true),
    // A server's owner or an admin puts it in maintenance. See Maintenance.
    'maintenance' => (bool) env('DUTC_STATUS_MAINTENANCE', true),

    // How 1.0.0 was set up. Only read once, when its page becomes the main page.
    'locked' => (bool) env('DUTC_STATUS_LOCKED', true),
    'title' => env('DUTC_STATUS_TITLE', 'Status'),
    'domain' => strtolower((string) env('DUTC_STATUS_DOMAIN', '')),
    'machines' => (bool) env('DUTC_STATUS_MACHINES', true),
    'backups' => (bool) env('DUTC_STATUS_BACKUPS', true),
    'certificates' => (bool) env('DUTC_STATUS_CERTIFICATES', true),
    'players' => (bool) env('DUTC_STATUS_PLAYERS', true),
];
