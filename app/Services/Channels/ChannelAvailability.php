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
    }

    /**
     * List every channel with its status and note, as a workspace sees it.
     *
     * @return list<array{kind: string, label: string, status: string, message: ?string, can_connect: bool}>
     */
    public function forWorkspace(Workspace $workspace): array
    {
        $settings = ChannelSetting::query()->get()->keyBy(fn (ChannelSetting $setting): string => $setting->kind->value);
        $beta = ChannelBetaWorkspace::query()->where('workspace_id', $workspace->id)->pluck('kind')->all();

        return array_map(function (ChannelKind $kind) use ($settings, $beta): array {
            $setting = $settings->get($kind->value);
            $status = $setting->status ?? ChannelStatus::Enabled;

            return ['kind' => $kind->value, 'label' => $kind->label(), 'status' => $status->value, 'message' => $setting?->message, 'can_connect' => $status->allowsConnecting(in_array($kind->value, $beta, true))];
        }, ChannelKind::cases());
    }
}
