<?php

namespace WindingDuke77\DutcMetrics\Jobs;

use App\Models\Server;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use WindingDuke77\DutcMetrics\Notifications\MonthlyReport;
use WindingDuke77\DutcMetrics\Report;

/** Queues one report per server that has readings in the month, for owners who did not turn it off. */
class SendMonthlyReports implements ShouldQueue
{
    use Queueable;

    // A retry would send again to everyone already sent to.
    public int $tries = 1;

    public int $timeout = 600;

    /** @param  string  $month  Y-m */
    public function __construct(public string $month) {}

    public function handle(): void
    {
        [$from, $to] = Report::range($this->month, (string) config('app.timezone'));

        Server::query()
            ->whereIn('id', Report::rows($from, $to)->select('server_id'))
            ->whereNotIn('owner_id', DB::table(Report::OPTOUT)->select('user_id'))
            ->with('user')
            ->chunkById(100, function (Collection $servers): void {
                foreach ($servers as $server) {
                    $report = Report::forServer($server->id, $this->month);
                    if ($report && $server->user) {
                        $server->user->notify(new MonthlyReport($server, $this->month, $report));
                    }
                }
            });
    }
}
