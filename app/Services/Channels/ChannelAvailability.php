<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Enums\Channels\ChannelKind;
use App\Enums\Channels\ChannelStatus;
use App\Exceptions\Channels\ChannelUnavailable;
use App\Models\Channels\ChannelBetaWorkspace;
use App\Models\Channels\ChannelSetting;
use App\Models\Workspaces\Workspace;

/** Whether each messaging channel is offered to a workspace, as super admins set it; a channel nobody has set is on. */
final readonly class ChannelAvailability
{
    /** Get a channel's status. */
    public function status(ChannelKind $kind): ChannelStatus
    {
        return ChannelSetting::query()->where('kind', $kind)->first()->status ?? ChannelStatus::Enabled;
    }

    /**
     * Refuse to connect an account on a channel that isn't offered to the workspace.
     *
     * @throws ChannelUnavailable
     */
    public function assertCanConnect(ChannelKind $kind, Workspace $workspace): void
    {
        $inBeta = ChannelBetaWorkspace::query()->where('kind', $kind->value)->where('workspace_id', $workspace->id)->exists();

        if (! $this->status($kind)->allowsConnecting($inBeta)) {
            throw new ChannelUnavailable($kind);
        }

        if (ChannelSetting::query()->where('kind', $kind)->first()?->allowsPlan($workspace->currentPlan()?->id) === false) {
            throw ChannelUnavailable::notOnPlan($kind);
        }
    }

    /**
     * List every channel with its status, note and listing, as a workspace sees it, in the order super admins set.
     *
     * @return list<array{kind: string, label: string, status: string, message: ?string, can_connect: bool, on_plan: bool, tagline: ?string, planned: list<string>, badge: ?string, launches_at: ?string}>
     */
    public function forWorkspace(Workspace $workspace): array
    {
        $settings = ChannelSetting::query()->get()->keyBy(fn (ChannelSetting $setting): string => $setting->kind->value);
        $beta = ChannelBetaWorkspace::query()->where('workspace_id', $workspace->id)->pluck('kind')->all();
        $planId = $settings->contains(fn (ChannelSetting $setting): bool => ($setting->allowed_plan_ids ?? []) !== []) ? $workspace->currentPlan()?->id : null;
        $kinds = ChannelKind::cases();
        $position = array_flip(array_map(fn (ChannelKind $kind): string => $kind->value, $kinds));
        usort($kinds, fn (ChannelKind $first, ChannelKind $second): int => [$settings->get($first->value)->sort_order ?? PHP_INT_MAX, $position[$first->value]] <=> [$settings->get($second->value)->sort_order ?? PHP_INT_MAX, $position[$second->value]]);

        return array_map(function (ChannelKind $kind) use ($settings, $beta, $planId): array {
            $setting = $settings->get($kind->value);
            $status = $setting->status ?? ChannelStatus::Enabled;
            $onPlan = $setting?->allowsPlan($planId) ?? true;

            return [
                'kind' => $kind->value,
                'label' => $kind->label(),
                'status' => $status->value,
                'message' => $onPlan ? $setting?->message : "{$kind->label()} isn't included in your plan.",
                'can_connect' => $onPlan && $status->allowsConnecting(in_array($kind->value, $beta, true)),
                'on_plan' => $onPlan,
                'tagline' => $setting?->tagline,
                'planned' => $setting->planned ?? [],
                'badge' => $setting?->currentBadge()?->value,
                'launches_at' => $status === ChannelStatus::ComingSoon && $setting?->show_launch_date === true ? $setting->scheduled_for?->toIso8601String() : null,
            ];
        }, $kinds);
    }
}
