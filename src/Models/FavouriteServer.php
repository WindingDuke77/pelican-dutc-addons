<?php

namespace WindingDuke77\DutcServers\Models;

use Illuminate\Database\Eloquent\Model;

class FavouriteServer extends Model
{
    protected $table = 'dutc_favourite_servers';

    protected $fillable = ['user_id', 'server_id'];
}
