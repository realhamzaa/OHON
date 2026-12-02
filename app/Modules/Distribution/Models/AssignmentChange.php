<?php

namespace App\Modules\Distribution\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AssignmentChange extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['organization_id', 'assignment_id', 'from_center_id', 'to_center_id', 'changed_by', 'reason', 'after_approval'];

    protected $casts = ['after_approval' => 'boolean'];
}
