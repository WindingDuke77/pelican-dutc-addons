<?php

return [
    // Comments of paired DNS records made by an earlier version, so they are still updated and removed.
    // Several can be given, separated by "|".
    'legacy_record_comments' => array_values(array_filter(explode('|', (string) env('DUTC_LEGACY_RECORD_COMMENTS', '')))),
];
