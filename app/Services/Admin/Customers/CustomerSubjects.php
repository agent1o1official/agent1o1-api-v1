<?php

declare(strict_types=1);

namespace App\Services\Admin\Customers;

use App\Enums\Admin\SuperAdminAbility;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;

/** The two kinds of record a customer page is about, and the label notes, tags and the audit log use for each. */
final readonly class CustomerSubjects
{
    public const string USER = 'user';

    public const string WORKSPACE = 'workspace';

    /** Get the label of a record. */
    public static function label(User|Workspace $subject): string
    {
        return $subject instanceof User ? self::USER : self::WORKSPACE;
    }

    /** Get the ability that lets a super admin look at a kind of record. */
    public static function viewAbility(string $type): SuperAdminAbility
    {
        return $type === self::USER ? SuperAdminAbility::UsersView : SuperAdminAbility::WorkspacesView;
    }
}
