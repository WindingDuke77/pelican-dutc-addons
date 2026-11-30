<?php

namespace WindingDuke77\DutcGames\Models;

use Illuminate\Database\Eloquent\Model;

/** The last backdoor scan, FastDL sync or FiveM install of a server. */
class Run extends Model
{
    protected $table = 'dutc_games_runs';

    protected $fillable = ['server_id', 'kind', 'status', 'data', 'error', 'started_at', 'finished_at'];

    protected $casts = ['data' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];

    public static function for(int $serverId, string $kind): ?self
    {
        return static::query()->where('server_id', $serverId)->where('kind', $kind)->first();
    }

    /** A run that died with its worker would stay "running" for ever; after an hour it no longer blocks a new one. */
    public function isRunning(): bool
    {
        return $this->status === 'running' && $this->started_at?->gt(now()->subHour());
    }

    /** Marks a new run as started unless one is already going; false when one is. */
    public static function start(int $serverId, string $kind): bool
    {
        $run = static::for($serverId, $kind);
        if ($run?->isRunning()) {
            return false;
        }

        static::query()->updateOrCreate(['server_id' => $serverId, 'kind' => $kind], [
            'status' => 'running', 'error' => null, 'started_at' => now(), 'finished_at' => null,
        ]);

        return true;
    }

    /** @param array<string, mixed>|null $data null keeps the last good result (a failed sync keeps its list of uploaded files) */
    public static function finish(int $serverId, string $kind, ?array $data, ?string $error = null): void
    {
        static::query()->updateOrCreate(['server_id' => $serverId, 'kind' => $kind], [
            'status' => $error === null ? 'done' : 'failed', 'error' => $error, 'finished_at' => now(),
        ] + ($data === null ? [] : ['data' => $data]));
    }
}
