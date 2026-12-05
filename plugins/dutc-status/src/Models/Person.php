<?php

namespace WindingDuke77\DutcStatus\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An admin's choices for one person. Each empty value means the panel's setting.
 *
 * @property int $user_id
 * @property ?bool $allowed
 * @property ?int $pages
 * @property ?int $servers
 */
class Person extends Model
{
    protected $table = 'dutc_status_people';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['allowed' => 'boolean', 'pages' => 'integer', 'servers' => 'integer'];
    }
}
