<?php

// Set in Admin, Plugins, DUTC Admin, Settings (written to .env). A part that is off is not shown and does nothing.
return [
    'egg_catalog' => (bool) env('DUTC_ADMIN_EGG_CATALOG', true),
    'egg_variables' => (bool) env('DUTC_ADMIN_EGG_VARIABLES', true),
    'tags' => (bool) env('DUTC_ADMIN_TAGS', true),
    'packages' => (bool) env('DUTC_ADMIN_PACKAGES', true),
    'switch_groups' => (bool) env('DUTC_ADMIN_SWITCH_GROUPS', true),
    'redaction' => (bool) env('DUTC_ADMIN_REDACTION', true),
    // Export to CSV on Admin, Activity.
    'audit_export' => (bool) env('DUTC_ADMIN_AUDIT_EXPORT', true),
    'locations' => (bool) env('DUTC_ADMIN_LOCATIONS', true),
    'migrator' => (bool) env('DUTC_ADMIN_MIGRATOR', true),
    // "Clone" and "Create Package" on the admin server page.
    'server_actions' => (bool) env('DUTC_ADMIN_SERVER_ACTIONS', true),
    // A daily check of eggs in use against their source, with a notice and an Update egg button.
    'egg_updates' => (bool) env('DUTC_ADMIN_EGG_UPDATES', true),
    // Start, Stop, Restart and Kill for the ticked servers on Admin, Servers.
    'bulk_power' => (bool) env('DUTC_ADMIN_BULK_POWER', true),

    // How long the egg catalogue is kept before it is fetched again, in minutes.
    'catalog_cache_minutes' => (int) env('DUTC_ADMIN_CATALOG_CACHE_MINUTES', 360),

    // Egg Switching: may server owners switch between the eggs in a switch group? Also set from Admin, Egg Switching.
    'egg_switching' => (bool) env('DUTC_EGG_SWITCHING', false),
];
