<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Relations\Pivot;

class WorkspaceUser extends Pivot
{
    use HasUlids;

    protected $table = 'workspace_user';

    public $incrementing = false;

    protected $keyType = 'string';
}
