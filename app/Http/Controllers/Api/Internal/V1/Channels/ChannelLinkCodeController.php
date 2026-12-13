<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Channels;

use App\Enums\Channels\ChannelAccountStatus;
use App\Enums\Channels\ChannelKind;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Channels\ChannelAccount;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\ChannelLinkCodes;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Issue the signed-in member a code to link their account on a messaging service, with one-tap links where the service has them. */
final class ChannelLinkCodeController extends Controller
{
    /** Issue one. */
    public function store(Workspace $workspace, #[CurrentUser] User $user, ChannelLinkCodes $codes): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::ChannelView]);

        $code = $codes->issue($workspace, $user);

        $links = ChannelAccount::query()
            ->where('workspace_id', $workspace->id)
            ->where('kind', ChannelKind::Telegram)
            ->where('status', ChannelAccountStatus::Active)
            ->get()
            ->map(fn (ChannelAccount $account): ?array => filled($account->settings['username'] ?? null) ? ['account_id' => $account->id, 'kind' => $account->kind->value, 'url' => 'https://t.me/'.Cast::string($account->settings['username']).'?start='.$code] : null)
            ->filter()
            ->values();

        return ApiResponse::success([
            'code' => $code,
            'instruction' => "Send \"link {$code}\" to the bot from the account you want to link.",
            'links' => $links,
            'expires_in_minutes' => ChannelLinkCodes::VALID_MINUTES,
        ]);
    }
}
