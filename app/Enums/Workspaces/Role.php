<?php

declare(strict_types=1);

namespace App\Enums\Workspaces;

/** What a member may do in a workspace; each role adds to the one below it. */
enum Role: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Editor = 'editor';
    case Member = 'member';
    case Viewer = 'viewer';

    /**
     * Get every permission the role has.
     *
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Viewer => Permission::viewerGrants(),
            self::Member => [...self::Viewer->permissions(), ...Permission::memberGrants()],
            self::Editor => [...self::Member->permissions(), ...Permission::editorGrants()],
            self::Admin => [...self::Editor->permissions(), ...Permission::adminGrants()],
            self::Owner => [...self::Admin->permissions(), ...Permission::ownerGrants()],
        };
    }

    /** Determine whether the role has the permission. */
    public function has(Permission $permission): bool
    {
        return in_array($permission, $this->permissions(), strict: true);
    }

    /**
     * Get the roles that can be given by invitation or role change; the owner comes from the workspace itself.
     *
     * @return list<self>
     */
    public static function assignable(): array
    {
        return [self::Admin, self::Editor, self::Member, self::Viewer];
    }
}
