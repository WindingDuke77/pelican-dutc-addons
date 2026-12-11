<?php

namespace WindingDuke77\DutcAdmin\Jobs;

use App\Facades\Activity;
use App\Models\Server;
use App\Models\User;
use App\Repositories\Daemon\DaemonServerRepository;
use Filament\Notifications\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Throwable;

/**
 * Sends one power signal to the next 5 servers, then queues itself for the next 5. The last batch sends the admin one
 * notification with what worked, what failed and what was skipped.
 */
class BulkPower implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public const SIGNALS = ['start' => 'Start', 'stop' => 'Stop', 'restart' => 'Restart', 'kill' => 'Kill'];

    public const BATCH = 5;

    public int $tries = 1;

    // 5 calls at Pelican's 15 second daemon timeout, inside the queue's 90 second retry window.
    public int $timeout = 85;

    /**
     * @param  list<list<int>>  $batches  server ids, the first batch is sent by this job
     * @param  array{ok: list<string>, failed: list<string>, skipped: list<string>}  $done
     */
    public function __construct(
        public int $userId,
        public string $signal,
        public array $batches,
        public array $done = ['ok' => [], 'failed' => [], 'skipped' => []],
    ) {}

    /** Splits the ticked servers into batches. @param  array<int|string>  $ids  @return list<list<int>> */
    public static function batches(array $ids): array
    {
        return array_chunk(array_values(array_unique(array_map('intval', $ids))), self::BATCH);
    }

    /** "a, b, c" or, past $max names, "a, b and 3 more". @param  list<string>  $names */
    public static function nameList(array $names, int $max = 20): string
    {
        $more = count($names) - $max;

        return implode(', ', array_slice($names, 0, $max)) . ($more > 0 ? " and $more more" : '');
    }

    /**
     * @param  array{ok: list<string>, failed: list<string>, skipped: list<string>}  $done
     * @return array{0: string, 1: string} title and body
     */
    public static function summary(string $signal, array $done): array
    {
        $total = count($done['ok']) + count($done['failed']) + count($done['skipped']);
        $title = (self::SIGNALS[$signal] ?? $signal) . ' sent to ' . count($done['ok']) . " of $total " . ($total === 1 ? 'server' : 'servers');
        $body = array_filter([
            $done['failed'] ? 'Failed: ' . self::nameList($done['failed']) . '.' : '',
            $done['skipped'] ? 'Skipped: ' . self::nameList($done['skipped']) . '.' : '',
        ]);

        return [$title, implode(' ', $body)];
    }

    public function handle(DaemonServerRepository $daemon): void
    {
        $user = User::query()->find($this->userId);
        if (!$user || !config('dutc-admin.bulk_power') || !isset(self::SIGNALS[$this->signal])) {
            return;
        }

        $ids = array_shift($this->batches) ?? [];
        foreach (Server::query()->with('node')->whereIn('id', $ids)->orderBy('name')->get() as $server) {
            // Checked again here, as a server can change between the click and its batch.
            $skip = match (true) {
                !$user->canTarget($server->node) || !$user->can('update server', $server) => 'not allowed',
                $server->isInConflictState() => strtolower($server->status?->getLabel() ?? 'busy'),
                default => null,
            };

            if ($skip !== null) {
                $this->done['skipped'][] = "{$server->name} ($skip)";

                continue;
            }

            try {
                // power() logs server:power.<signal> itself; this makes the admin its actor.
                Activity::actor($user);
                $daemon->setServer($server)->power($this->signal);
                $this->done['ok'][] = $server->name;
            } catch (Throwable $exception) {
                Activity::reset();
                report($exception);
                $this->done['failed'][] = $server->name;
            }
        }

        if ($this->batches) {
            self::dispatch($this->userId, $this->signal, $this->batches, $this->done);

            return;
        }

        [$title, $body] = self::summary($this->signal, $this->done);
        Notification::make()
            ->title($title)
            ->body($body ?: null)
            ->status($this->done['failed'] || $this->done['skipped'] ? 'warning' : 'success')
            ->sendToDatabase($user);
    }
}
