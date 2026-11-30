<?php

namespace WindingDuke77\DutcGames\Models;

use Illuminate\Database\Eloquent\Model;

/** A mod installed from CurseForge; its file name changes with every version, so it is remembered here. */
class Install extends Model
{
    protected $table = 'dutc_games_installs';

    protected $fillable = ['server_id', 'source', 'project_id', 'name', 'folder', 'file_name', 'file_id'];
}
