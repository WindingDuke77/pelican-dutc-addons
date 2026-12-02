<?php

namespace WindingDuke77\DutcGames\Models;

use Illuminate\Database\Eloquent\Model;

/** A mod or plugin an admin offers to servers; installed from the server's Mod Library. */
class LibraryMod extends Model
{
    protected $table = 'dutc_mods';

    protected $fillable = ['name', 'description', 'egg_ids', 'install_script', 'uninstall_script'];

    protected $casts = ['egg_ids' => 'array'];

    protected static function booted(): void
    {
        // SQLite hands a deleted mod's id to the next one, which would then show as installed on old servers.
        static::deleted(fn (self $mod) => Install::query()->where('source', 'library')->where('project_id', $mod->id)->delete());
    }
}
