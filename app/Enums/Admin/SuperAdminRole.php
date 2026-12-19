<?php

declare(strict_types=1);

namespace App\Enums\Admin;

/**
 * A super admin holds exactly one role, platform-wide (unlike a workspace
 * role, which is per workspace). See `config/super_admin_roles.php`.
 */
enum SuperAdminRole: string
{
    case Owner = 'owner';
    case Operator = 'operator';
    case Finance = 'finance';
    case Support = 'support';
    case Viewer = 'viewer';

    /** Get the role's name as shown. */
    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** Determine whether the role holds an ability. */
    public function allows(SuperAdminAbility $ability): bool
    {
        $granted = config()->array("super_admin_roles.roles.{$this->value}", []);

        return in_array('*', $granted, true) || in_array($ability->value, $granted, true);
    }

    /**
     * Get every ability the role holds.
     *
     * @return list<string>
     */
    public function abilities(): array
    {
        return array_values(array_map(fn (SuperAdminAbility $ability): string => $ability->value, array_filter(SuperAdminAbility::cases(), $this->allows(...))));
    }
}
