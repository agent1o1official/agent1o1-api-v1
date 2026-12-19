<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Integrations;

use App\Enums\Integrations\NodeCategoryKind;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Integrations\NodeCategory;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Pin or unpin an app, so "Your apps" follows the user across browsers. */
final class NodeCategoryPinController extends Controller
{
    /** Pin or unpin it; only apps can be pinned. */
    public function update(Request $request, NodeCategory $nodeCategory, #[CurrentUser] User $user): JsonResponse
    {
        $request->validate(['is_pinned' => ['required', 'boolean']]);
        abort_unless($nodeCategory->kind === NodeCategoryKind::App, 404, 'Only apps can be pinned.');

        if ($request->boolean('is_pinned')) {
            $nodeCategory->pinnedByUsers()->syncWithoutDetaching([$user->id]);
        } else {
            $nodeCategory->pinnedByUsers()->detach($user->id);
        }

        return ApiResponse::success(['is_pinned' => $request->boolean('is_pinned')], 'Pin updated.');
    }
}
