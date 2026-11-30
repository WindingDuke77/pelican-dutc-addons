<?php

namespace WindingDuke77\DutcAdmin\Services;

use App\Models\Allocation;
use App\Models\Egg;
use App\Models\Server;
use App\Models\ServerVariable;
use App\Services\Deployment\FindViableNodesService;
use App\Services\Servers\ServerCreationService;
use Illuminate\Support\Arr;
use WindingDuke77\DutcAdmin\Models\Package;
use RuntimeException;

/** New servers from a package, or as a copy of another server, on the first free port that fits. */
final class ServerMaker
{
    public function fromPackage(Package $package, string $name, int $ownerId): Server
    {
        $egg = $package->egg;

        return $this->make([
            'name' => $name,
            'owner_id' => $ownerId,
            'egg_id' => $egg->id,
            'image' => $package->image ?: Arr::first($egg->docker_images),
            'startup' => Arr::first($egg->startup_commands),
            'cpu' => $package->cpu,
            'memory' => $package->memory,
            'disk' => $package->disk,
            'swap' => 0,
            'io' => 500,
            'environment' => $this->defaults($egg),
            'oom_killer' => false,
            'database_limit' => $package->database_limit,
            'allocation_limit' => $package->allocation_limit,
            'backup_limit' => $package->backup_limit,
        ], $package->node_tags ?? []);
    }

    /** Same game, image, startup, limits and settings; not the files, ports beyond one, databases or backups. */
    public function cloneOf(Server $server, string $name, int $ownerId): Server
    {
        $environment = ServerVariable::query()->where('server_id', $server->id)->with('variable')->get()
            ->filter(fn (ServerVariable $row) => $row->variable)
            ->mapWithKeys(fn (ServerVariable $row) => [$row->variable->env_variable => $row->variable_value])
            ->all();

        return $this->make([
            'name' => $name,
            'owner_id' => $ownerId,
            'description' => $server->description,
            'egg_id' => $server->egg_id,
            'image' => $server->image,
            'startup' => $server->startup,
            'cpu' => $server->cpu,
            'memory' => $server->memory,
            'disk' => $server->disk,
            'swap' => $server->swap,
            'io' => $server->io,
            'threads' => $server->threads,
            'environment' => $environment + $this->defaults($server->egg),
            'oom_killer' => (bool) $server->oom_killer,
            'database_limit' => $server->database_limit,
            'allocation_limit' => $server->allocation_limit,
            'backup_limit' => $server->backup_limit,
        ], [], $server->node_id);
    }

    /**
     * Pelican's deployment only assigns a port when ports are named, so this picks the first free one on a node with
     * room that the admin's role may use, trying $preferNode first.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<int, string>  $nodeTags
     */
    private function make(array $attributes, array $nodeTags = [], ?int $preferNode = null): Server
    {
        $nodes = app(FindViableNodesService::class)
            ->handle((int) $attributes['memory'], (int) $attributes['disk'], (int) $attributes['cpu'], $nodeTags)
            ->filter(fn ($node) => user()?->canTarget($node));

        $free = fn (array $nodeIds) => Allocation::query()->whereIn('node_id', $nodeIds)->whereNull('server_id')
            ->orderBy('node_id')->orderBy('port')->first();
        $allocation = ($preferNode && $nodes->contains('id', $preferNode) ? $free([$preferNode]) : null)
            ?? $free($nodes->pluck('id')->all())
            ?? throw new RuntimeException($nodes->isEmpty()
                ? 'No node has enough free memory, disk and CPU for this server.'
                : 'No node with room for this server has a free port. Add ports to a node first.');

        return app(ServerCreationService::class)->handle($attributes + [
            'allocation_id' => $allocation->id,
            'node_id' => $allocation->node_id,
            'skip_scripts' => false,
            'start_on_completion' => false,
        ]);
    }

    /** @return array<string, ?string> */
    private function defaults(Egg $egg): array
    {
        return $egg->variables->mapWithKeys(fn ($variable) => [$variable->env_variable => $variable->default_value])->all();
    }
}
