<?php

namespace WindingDuke77\DutcStatus\Models;

use App\Models\Node;
use App\Models\Server;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One thing on a status page. On the main page the panel, nodes and servers add themselves (see Checker::addMissing); http and tcp
 * checks are added by an admin. Only the label, note and section are ever sent to a visitor.
 *
 * @property int $id
 * @property ?int $page_id
 * @property string $kind panel, database, jobs, node, files, server, http or tcp
 * @property ?int $node_id
 * @property ?int $server_id
 * @property string $label
 * @property ?string $note
 * @property string $section
 * @property ?array<string, mixed> $target
 * @property bool $shown
 * @property bool $always_on a stopped server counts as down
 * @property bool $answers a Minecraft server must also answer
 * @property int $sort
 * @property string $state up, down, off, starting, maintenance or unknown
 * @property ?array<string, mixed> $reading
 * @property ?Node $node
 * @property ?Server $server
 */
class Item extends Model
{
    protected $table = 'dutc_status_items';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['target' => 'array', 'reading' => 'array', 'shown' => 'boolean', 'always_on' => 'boolean', 'answers' => 'boolean'];
    }

    protected static function booted(): void
    {
        // An admin's change shows straight away. The checker saves quietly, so its minute of readings does not clear it.
        static::saved(fn (Item $item) => cache()->forget(Page::dataKey((int) $item->page_id)));
        static::deleted(fn (Item $item) => cache()->forget(Page::dataKey((int) $item->page_id)));
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    public function node(): BelongsTo
    {
        return $this->belongsTo(Node::class);
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function custom(): bool
    {
        return in_array($this->kind, ['http', 'tcp'], true);
    }
}
