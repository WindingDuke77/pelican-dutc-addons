<?php

/*
 * DUTC Migrator export, for Pterodactyl 0.7.x / 1.x and Pelican.
 *
 * Run it on the machine of the panel you are leaving, as a user who can read that panel's files:
 *
 *     php dutc-export.php /var/www/pterodactyl > dutc-export.json
 *
 * It only reads. The file holds password hashes and node settings: copy it to the new panel, import it there,
 * then delete every copy.
 */

$root = rtrim($argv[1] ?? '', '/');
if ($root === '' || !is_file("$root/artisan")) {
    // error_log goes to stderr on the command line, so the usage never ends up in the export file.
    error_log('Usage: php dutc-export.php /path/to/old/panel > dutc-export.json');
    exit(1);
}

require "$root/vendor/autoload.php";
$app = require "$root/bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$db = $app['db']->connection();
$schema = $db->getSchemaBuilder();
$pelican = $schema->hasColumn('servers', 'uuid_short');

// The first of these columns the row has (Pterodactyl and Pelican name a few differently).
$pick = function (object $row, string ...$names) {
    foreach ($names as $name) {
        if (property_exists($row, $name)) {
            return $row->{$name};
        }
    }

    return null;
};

$rootAdmins = $pelican
    ? $db->table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
        // Pelican stores the morph alias "user" (older builds the class name); LIKE is case-sensitive on PostgreSQL.
        ->where('roles.name', 'Root Admin')->whereIn('model_type', ['user', 'App\\Models\\User'])->pluck('model_id')->all()
    : [];

$users = $db->table('users')->get()->map(fn ($u) => [
    'id' => (int) $u->id,
    'uuid' => $u->uuid ?? null,
    'username' => $u->username,
    'email' => $u->email,
    'password' => $u->password,
    'language' => $u->language ?? 'en',
    'external_id' => $u->external_id ?? null,
    'root_admin' => $pelican ? in_array($u->id, $rootAdmins) : (bool) ($u->root_admin ?? false),
]);

$locations = $schema->hasTable('locations')
    ? $db->table('locations')->get()->map(fn ($l) => ['id' => (int) $l->id, 'short' => $l->short, 'description' => $l->long ?? null])
    : collect();

$nodes = $db->table('nodes')->get()->map(fn ($n) => [
    'id' => (int) $n->id,
    'name' => $n->name,
    'description' => $n->description ?? null,
    'fqdn' => $n->fqdn,
    'scheme' => $n->scheme,
    'behind_proxy' => (bool) ($n->behind_proxy ?? false),
    'maintenance_mode' => (bool) ($n->maintenance_mode ?? false),
    'public' => (bool) ($n->public ?? true),
    'memory' => (int) $n->memory,
    'memory_overallocate' => (int) ($n->memory_overallocate ?? 0),
    'disk' => (int) $n->disk,
    'disk_overallocate' => (int) ($n->disk_overallocate ?? 0),
    'cpu' => (int) ($n->cpu ?? 0),
    'cpu_overallocate' => (int) ($n->cpu_overallocate ?? 0),
    'upload_size' => (int) ($n->upload_size ?? 100),
    'daemon_listen' => (int) $pick($n, 'daemon_listen', 'daemonListen'),
    'daemon_sftp' => (int) $pick($n, 'daemon_sftp', 'daemonSFTP'),
    'daemon_base' => $pick($n, 'daemon_base', 'daemonBase'),
    'location_id' => isset($n->location_id) ? (int) $n->location_id : null,
    'tags' => isset($n->tags) ? (json_decode((string) $n->tags, true) ?: []) : [],
]);

$allocations = $db->table('allocations')->get()->map(fn ($a) => [
    'id' => (int) $a->id,
    'node_id' => (int) $a->node_id,
    'ip' => $a->ip,
    'ip_alias' => $a->ip_alias ?? null,
    'port' => (int) $a->port,
    'server_id' => isset($a->server_id) ? (int) $a->server_id : null,
    'notes' => $a->notes ?? null,
]);

// Each egg in the panel's own export format, which the new panel's egg importer reads.
$eggs = $db->table('eggs')->get()->map(function ($e) use ($app, $pelican) {
    try {
        $export = $pelican
            ? $app->make('App\\Services\\Eggs\\Sharing\\EggExporterService')->handle((int) $e->id, constant('App\\Enums\\EggFormat::JSON'))
            : $app->make('Pterodactyl\\Services\\Eggs\\Sharing\\EggExporterService')->handle((int) $e->id);
    } catch (Throwable) {
        $export = null;
    }

    return ['id' => (int) $e->id, 'uuid' => $e->uuid ?? null, 'name' => $e->name, 'export' => $export];
});

$variables = $db->table('server_variables')
    ->join('egg_variables', 'egg_variables.id', '=', 'server_variables.variable_id')
    ->get(['server_variables.server_id', 'egg_variables.env_variable', 'server_variables.variable_value'])
    ->groupBy('server_id');

$servers = $db->table('servers')->get()->map(fn ($s) => [
    'id' => (int) $s->id,
    'uuid' => $s->uuid,
    'uuid_short' => $pick($s, 'uuid_short', 'uuidShort'),
    'node_id' => (int) $s->node_id,
    'name' => $s->name,
    'description' => $s->description ?? '',
    'owner_id' => (int) $s->owner_id,
    'memory' => (int) $s->memory,
    'swap' => (int) $s->swap,
    'disk' => (int) $s->disk,
    'io' => (int) $s->io,
    'cpu' => (int) $s->cpu,
    'threads' => $s->threads ?? null,
    'oom_killer' => $pelican ? (bool) $s->oom_killer : !($s->oom_disabled ?? true),
    'allocation_id' => (int) $s->allocation_id,
    'egg_id' => (int) $s->egg_id,
    'startup' => $s->startup,
    'image' => $s->image,
    'skip_scripts' => (bool) ($s->skip_scripts ?? false),
    'external_id' => $s->external_id ?? null,
    'allocation_limit' => (int) ($s->allocation_limit ?? 0),
    'database_limit' => (int) ($s->database_limit ?? 0),
    'backup_limit' => (int) ($s->backup_limit ?? 0),
    'variables' => collect($variables->get($s->id, []))->mapWithKeys(fn ($v) => [$v->env_variable => $v->variable_value])->all(),
]);

echo json_encode([
    'format' => 'dutc-migrator',
    'version' => 1,
    'source' => $pelican ? 'pelican' : 'pterodactyl',
    'app_version' => config('app.version'),
    'exported_at' => date(DATE_ATOM),
    'users' => $users,
    'locations' => $locations,
    'nodes' => $nodes,
    'allocations' => $allocations,
    'eggs' => $eggs,
    'servers' => $servers,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
