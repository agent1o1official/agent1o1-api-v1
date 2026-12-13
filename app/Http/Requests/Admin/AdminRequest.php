<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Exceptions\Admin\AdminRefused;
use App\Models\Admin\SuperAdmin;
use App\Models\Admin\SuperAdminToken;
use Illuminate\Foundation\Http\FormRequest;

/** A request to the super admin panel, which knows its signed-in super admin and session. */
class AdminRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * Get the signed-in super admin.
     *
     * @throws AdminRefused
     */
    public function admin(): SuperAdmin
    {
        $admin = $this->user('super-admin');

        if (! $admin instanceof SuperAdmin) {
            throw new AdminRefused('Unauthenticated.', 401);
        }

        return $admin;
    }

    /**
     * Get the session the request came in on.
     *
     * @throws AdminRefused
     */
    public function adminToken(): SuperAdminToken
    {
        $token = $this->attributes->get('super_admin_token');

        if (! $token instanceof SuperAdminToken) {
            throw new AdminRefused('Unauthenticated.', 401);
        }

        return $token;
    }

    /** Get how many rows a page holds, between 1 and 100. */
    public function perPage(int $default = 25): int
    {
        return min(100, max(1, $this->integer('per_page', $default)));
    }
}
