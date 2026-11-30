<?php

return [
    // Every minute each server's reading is added to one row per step (in seconds) below, so the roll-ups are always
    // up to date. Rows older than the number of hours given are deleted. Charts use the finest step that covers their range.
    'keep_hours' => [
        60 => (int) env('DUTC_METRICS_KEEP_1M', 24),
        300 => (int) env('DUTC_METRICS_KEEP_5M', 24 * 7),
        3600 => (int) env('DUTC_METRICS_KEEP_1H', 24 * 90),
    ],
];
