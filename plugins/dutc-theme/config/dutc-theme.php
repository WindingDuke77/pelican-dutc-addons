<?php

// Set in Admin, Plugins, DUTC Theme, Settings (written to .env). Extras that use another add-on or plugin only show
// when that one is enabled too; the theme works the same without them.
return [
    // Favourite stars on the server cards and in the sidebar (needs DUTC Servers).
    'favourites' => (bool) env('DUTC_THEME_FAVOURITES', true),
    // A server's domain instead of its IP and port (needs DUTC Network with a subdomain or domain).
    'domains' => (bool) env('DUTC_THEME_DOMAINS', true),
    // Players on the cards and in the sidebar (needs the Player Counter plugin).
    'players' => (bool) env('DUTC_THEME_PLAYERS', true),
    // The console's graphs stay, empty, while a server is off.
    'offline_graphs' => (bool) env('DUTC_THEME_OFFLINE_GRAPHS', true),
    // Web addresses in notifications become links that open in a new tab.
    'notification_links' => (bool) env('DUTC_THEME_NOTIFICATION_LINKS', true),
    // Off: the theme is always dark. On: Pelican's own light, dark and system choice works, with a light version of the theme.
    'light_mode' => (bool) env('DUTC_THEME_LIGHT_MODE', false),
];
