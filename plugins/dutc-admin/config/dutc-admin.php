<?php

return [
    // How long the egg catalogue is kept before it is fetched again, in minutes.
    'catalog_cache_minutes' => 360,

    // Egg Switching: may server owners switch between the eggs in a switch group? Set from Admin, Egg Switching.
    'egg_switching' => (bool) env('DUTC_EGG_SWITCHING', false),
];
