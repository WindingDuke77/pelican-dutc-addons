<?php

namespace WindingDuke77\DutcAdmin\Models;

use Illuminate\Database\Eloquent\Model;

/** Eggs a server owner may switch between. */
class SwitchGroup extends Model
{
    protected $table = 'dutc_switch_groups';

    protected $fillable = ['name', 'egg_ids'];

    protected $casts = ['egg_ids' => 'array'];
}
