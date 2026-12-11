<?php

// Set in Admin, Plugins, DUTC Metrics, Settings (written to .env).
return [
    'fleet_page' => (bool) env('DUTC_METRICS_FLEET', true),          // Admin, Metrics
    'usage_history' => (bool) env('DUTC_METRICS_USAGE_HISTORY', true), // each server's Usage History page
    // Breakdown by location, while DUTC Admin and its Locations are on too.
    'locations' => (bool) env('DUTC_METRICS_LOCATIONS', true),
    'node_health' => (bool) env('DUTC_METRICS_NODE_HEALTH', true), // Node health table on Admin, Metrics
    'monthly_report' => (bool) env('DUTC_METRICS_MONTHLY_REPORT', true), // monthly usage email to server owners

    // Every minute each server's reading is added to one row per step (in seconds) below, so the roll-ups are always
    // up to date. Rows older than the number of hours given are deleted. Charts use the finest step that covers their range.
    'keep_hours' => [
        60 => (int) env('DUTC_METRICS_KEEP_1M', 24),
        300 => (int) env('DUTC_METRICS_KEEP_5M', 24 * 7),
        3600 => (int) env('DUTC_METRICS_KEEP_1H', 24 * 90),
    ],
];
