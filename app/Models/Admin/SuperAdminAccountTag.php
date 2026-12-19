<?php

declare(strict_types=1);

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** A short label super admins put on a user or workspace, such as "vip" or "at-risk". */
#[Fillable(['subject_type', 'subject_id', 'tag', 'super_admin_id'])]
class SuperAdminAccountTag extends Model
{
    use HasUuids;

    public const ?string UPDATED_AT = null;
}
