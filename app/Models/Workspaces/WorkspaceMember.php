<?php

declare(strict_types=1);

namespace App\Models\Workspaces;

use App\Actions\Workspaces\RevokeInvitationsSentBy;
use App\Enums\Workspaces\Permission;
use App\Enums\Workspaces\Role;
use App\Models\Auth\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Override;

/**
 * A user's place in a workspace, with their role.
 *
 * @property Role $role
 * @property-read Workspace $workspace
 */
#[Fillable(['workspace_id', 'user_id', 'role', 'invited_by', 'joined_at'])]
class WorkspaceMember extends Model
{
    use HasUuids;

    /** Forget the member's cached role whenever it changes, and withdraw their invitations once they may not invite. */
    #[Override]
    protected static function booted(): void
    {
        static::saved(self::forgetCachedRole(...));
        static::deleted(self::forgetCachedRole(...));

        // Hooked here so that removing, leaving, demoting and super admin removal are all covered.
        static::deleted(self::revokeSentInvitations(...));
        static::updated(function (self $member): void {
            if ($member->wasChanged('role') && ! $member->role->has(Permission::MemberInvite)) {
                self::revokeSentInvitations($member);
            }
        });
    }

    /**
     * Get the workspace.
     *
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * Get the member.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Forget the member's cached role, so their next request reads it again. */
    private static function forgetCachedRole(self $member): void
    {
        $workspaceId = $member->workspace_id;
        $userId = $member->user_id;

        Workspace::forgetRoleOf($workspaceId, $userId);

        // Another request can cache the old role again before an open transaction commits.
        DB::afterCommit(fn () => Workspace::forgetRoleOf($workspaceId, $userId));
    }

    /** Withdraw the invitations the member sent that nobody has accepted. */
    private static function revokeSentInvitations(self $member): void
    {
        resolve(RevokeInvitationsSentBy::class)->handle($member->workspace_id, $member->user_id);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => Role::class,
            'joined_at' => 'datetime',
        ];
    }
}
