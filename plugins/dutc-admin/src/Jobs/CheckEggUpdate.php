<?php

namespace WindingDuke77\DutcAdmin\Jobs;

use App\Models\Egg;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use WindingDuke77\DutcAdmin\Services\EggUpdates;

/** Compares one egg with its source. One job per egg, so a slow source cannot hold up the rest. */
class CheckEggUpdate implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $eggId) {}

    public function handle(): void
    {
        $egg = Egg::query()->find($this->eggId);

        if ($egg && config('dutc-admin.egg_updates')) {
            EggUpdates::check($egg);
        }
    }
}
