<?php

namespace WindingDuke77\DutcFiles\Models;

use Illuminate\Database\Eloquent\Model;

class FavouriteFile extends Model
{
    protected $table = 'dutc_favourite_files';

    protected $fillable = ['user_id', 'server_id', 'path', 'is_directory'];

    protected $casts = ['is_directory' => 'boolean'];
}
