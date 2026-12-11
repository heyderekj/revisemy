<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

class WorkspaceMember extends Pivot
{
    public const ROLE_OWNER = 'owner';

    public const ROLE_MEMBER = 'member';

    protected $table = 'workspace_members';

    public $incrementing = true;
}
