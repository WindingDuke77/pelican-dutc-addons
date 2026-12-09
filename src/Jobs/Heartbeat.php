<?php

namespace WindingDuke77\DutcStatus\Jobs;

use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

/** Put on the queue every minute; the queue works when the latest one has run. */
class Heartbeat implements ShouldQueue
{
    use Queueable;

    public const KEY = 'dutc-status.heartbeat';

    /** When the job the worker is on now started; set and cleared by the provider. */
    public const BUSY = 'dutc-status.job-busy';

    public function __construct(public int $at) {}

    public function handle(): void
    {
        cache()->put(self::KEY, $this->at, 3600);
    }
}
