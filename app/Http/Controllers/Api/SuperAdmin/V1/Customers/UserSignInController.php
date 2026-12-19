<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Customers;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Services\Admin\Audit\AdminAudit;
use Illuminate\Http\JsonResponse;

/** Show a user's recent sign-in history. */
final readonly class UserSignInController
{
    public function __construct(private AdminAudit $audit) {}

    /** List the latest fifty. */
    public function index(AdminRequest $request, User $user): JsonResponse
    {
        $this->audit->record($request->admin(), 'users.sign_ins_viewed', $user);

        return ApiResponse::success($user->authEvents()->latest('created_at')->limit(50)->get()->map(fn (object $event): array => ['event' => data_get($event, 'event'), 'ip_address' => data_get($event, 'ip_address'), 'user_agent' => data_get($event, 'user_agent'), 'created_at' => data_get($event, 'created_at')])->all());
    }
}
