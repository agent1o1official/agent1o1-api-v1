<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Billing;

use App\Actions\Billing\UpdateCreditNotifications;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\UpdateCreditNotificationsRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Show and change when owners and admins hear about credit usage. */
final class CreditNotificationController extends Controller
{
    /** Show the notification settings. */
    public function show(Workspace $workspace): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::BillingView]);

        return ApiResponse::success(['credit_notifications' => $this->state($workspace)]);
    }

    /** Change the settings. */
    public function update(UpdateCreditNotificationsRequest $request, Workspace $workspace, UpdateCreditNotifications $updateCreditNotifications): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::BillingManage]);

        $thresholds = $request->input('thresholds');

        $updateCreditNotifications->handle(
            $workspace,
            $request->has('out_of_credits_enabled') ? $request->boolean('out_of_credits_enabled') : null,
            is_array($thresholds) ? array_values(array_map(fn (mixed $value): int => is_numeric($value) ? (int) $value : 0, $thresholds)) : null,
            $request->has('thresholds'),
        );

        return ApiResponse::success(['credit_notifications' => $this->state($workspace->refresh())], 'Credit notification preferences updated.');
    }

    /**
     * Get the settings for the API.
     *
     * @return array<string, mixed>
     */
    private function state(Workspace $workspace): array
    {
        return [
            'out_of_credits_enabled' => $workspace->out_of_credits_notification_enabled,
            'thresholds' => $workspace->creditUsageNotificationThresholds(),
            'is_default' => $workspace->credit_usage_notification_thresholds === null,
            'default_thresholds' => config()->array('billing.credit_notifications.default_thresholds'),
            'maximum_thresholds' => config()->integer('billing.credit_notifications.maximum_thresholds'),
        ];
    }
}
