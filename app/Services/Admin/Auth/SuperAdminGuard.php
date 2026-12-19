<?php

declare(strict_types=1);

namespace App\Services\Admin\Auth;

use Illuminate\Auth\RequestGuard;
use Illuminate\Contracts\Auth\Authenticatable;
use Override;

/** The super-admin guard, which keeps its answer on the request rather than on itself, so one request's admin never carries over to the next in a long-lived worker. */
final class SuperAdminGuard extends RequestGuard
{
    /** Get the super admin of the current request. */
    #[Override]
    public function user(): ?Authenticatable
    {
        $attributes = $this->request->attributes;

        if ($attributes->has('super_admin_resolved')) {
            $admin = $attributes->get('super_admin');

            return $admin instanceof Authenticatable ? $admin : null;
        }

        $admin = call_user_func($this->callback, $this->request, $this->getProvider());
        $attributes->set('super_admin_resolved', true);
        $attributes->set('super_admin', $admin);

        return $admin instanceof Authenticatable ? $admin : null;
    }
}
