<?php

namespace WindingDuke77\DutcFiles\Models;

use Illuminate\Database\Eloquent\Model;

/** A folder that was cloned from a repository, so Pull knows where it came from. */
class GitRepo extends Model
{
    protected $table = 'dutc_git_repos';

    protected $fillable = ['server_id', 'path', 'url', 'branch'];
}
