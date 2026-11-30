<?php

return [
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
