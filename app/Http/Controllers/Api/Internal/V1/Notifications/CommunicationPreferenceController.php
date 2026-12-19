<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Notifications;

use App\Actions\Notifications\ChooseMarketing;
use App\Http\Controllers\Controller;
use App\Http\Requests\Notifications\UpdateCommunicationPreferencesRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Show and change whether the signed-in user gets marketing messages at all. */
final class CommunicationPreferenceController extends Controller
{
    /** Show the choice. */
    public function show(#[CurrentUser] User $user): JsonResponse
    {
        return ApiResponse::success($this->present($user));
    }

    /** Save the choice. */
    public function update(UpdateCommunicationPreferencesRequest $request, #[CurrentUser] User $user, ChooseMarketing $chooseMarketing): JsonResponse
    {
        return ApiResponse::success($this->present($chooseMarketing->handle($user, $request->boolean('marketing'))), 'Communication preferences saved.');
    }

    /**
     * Get the choice as the API shows it.
     *
     * @return array{marketing: bool, marketing_opted_out_at: ?string}
     */
    private function present(User $user): array
    {
        return ['marketing' => $user->marketing_opted_out_at === null, 'marketing_opted_out_at' => $user->marketing_opted_out_at?->toIso8601String()];
    }
}
