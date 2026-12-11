<?php

return [
    // Set in Admin, Plugins, DUTC Servers, Settings (written to .env). A part that is off is not shown.
    'favourite_servers' => (bool) env('DUTC_SERVERS_FAVOURITES', true),
    'kill_button' => (bool) env('DUTC_SERVERS_KILL', true),
    'details_page' => (bool) env('DUTC_SERVERS_DETAILS', true),
    'version_switch' => (bool) env('DUTC_SERVERS_VERSION_SWITCH', true),
    // "Make a backup first" on Change version, when the server has a free backup slot.
    'backup_first' => (bool) env('DUTC_SERVERS_BACKUP_FIRST', true),
    // Storage and subuser boxes, the Game column on backups, 2FA and last active on subusers, the audit log by day.
    'list_extras' => (bool) env('DUTC_SERVERS_LIST_EXTRAS', true),
    'reduced_logging' => (bool) env('DUTC_SERVERS_REDUCED_LOGGING', true),
    'backup_explorer' => (bool) env('DUTC_SERVERS_BACKUP_EXPLORER', true),
    // Tell a server's owner, in the panel and by email, when it stops without anybody stopping it.
    'crash_alerts' => (bool) env('DUTC_SERVERS_CRASH_ALERTS', true),
    // Each user picks, on their profile, which server list tab (My, Others', All) opens first.
    'list_tab' => (bool) env('DUTC_SERVERS_LIST_TAB', true),
    // Plain text notes on Server Details: everyone on the server reads them, the owner and admins change them.
    'notes' => (bool) env('DUTC_SERVERS_NOTES', true),
    // Saved console commands as buttons above the console, up to 12 per server.
    'console_buttons' => (bool) env('DUTC_SERVERS_CONSOLE_BUTTONS', true),
    // "From a template" on the Schedules page: daily restart, nightly backup, restart every 12 hours.
    'schedule_templates' => (bool) env('DUTC_SERVERS_SCHEDULE_TEMPLATES', true),
    // Owners can have a Minecraft Java, Source or Rust server stop when nobody has been on for a while.
    'idle_shutdown' => (bool) env('DUTC_SERVERS_IDLE_SHUTDOWN', true),
    // Extras that use another add-on or plugin, only while that one is enabled too.
    'domains' => (bool) env('DUTC_SERVERS_DOMAINS', true),          // DUTC Network
    'players' => (bool) env('DUTC_SERVERS_PLAYERS', true),          // Player Counter
    'switch_groups' => (bool) env('DUTC_SERVERS_SWITCH_GROUPS', true), // DUTC Admin's egg switching
    'status_maintenance' => (bool) env('DUTC_SERVERS_STATUS_MAINTENANCE', true), // DUTC Status: no crash alerts in maintenance

    // Eggs offered by "Change version", by name, in this order. Only ones that exist are shown.
    'editions' => ['Vanilla Minecraft', 'Paper', 'Purpur', 'Spigot', 'Folia', 'Fabric', 'Quilt', 'Forge Minecraft', 'NeoForge'],

    // Startup variables that hold the game version, checked in this order.
    'version_variables' => ['MC_VERSION', 'MINECRAFT_VERSION', 'VANILLA_VERSION', 'VERSION', 'SERVER_VERSION'],

    // Audit log events a subuser with "Reduced logging" keeps without details (which file, which command).
    'reduced_logging_events' => ['server:file.read', 'server:file.download', 'server:console.command'],

    // Written by Admin, Server Splitter.
    'splitter' => [
        'enabled' => (bool) env('DUTC_SPLITTER_ENABLED', false),
        // Egg ids a split server may use; empty allows every egg.
        'eggs' => array_values(array_filter(array_map('intval', explode(',', (string) env('DUTC_SPLITTER_EGGS', ''))))),
        // The least each server keeps, the new one and the one it came from (MiB, MiB, % of a core).
        'min_memory' => (int) env('DUTC_SPLITTER_MIN_MEMORY', 512),
        'min_disk' => (int) env('DUTC_SPLITTER_MIN_DISK', 1024),
        'min_cpu' => (int) env('DUTC_SPLITTER_MIN_CPU', 50),
        'max_children' => (int) env('DUTC_SPLITTER_MAX_CHILDREN', 3),
    ],

    'explorer' => [
        // Backups with more files and folders than this are not listed, so a listing fits in the panel's memory.
        'max_entries' => (int) env('DUTC_EXPLORER_MAX_ENTRIES', 100000),
    ],
];
