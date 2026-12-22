<?php

declare(strict_types=1);

namespace App\Services\Admin\System;

use App\Actions\Notifications\SendNotification;
use App\Enums\Channels\ChannelKind;
use App\Enums\Channels\ChannelStatus;
use App\Jobs\Admin\TellChannelUsersJob;
use App\Models\Admin\SuperAdmin;
use App\Models\Auth\User;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelBetaWorkspace;
use App\Models\Channels\ChannelInterest;
use App\Models\Channels\ChannelMessage;
use App\Models\Channels\ChannelSetting;
use App\Models\Channels\ChannelStatusChange;
use App\Notifications\Channels\ChannelOpened;
use App\Services\Admin\Alerts\SecurityAlerter;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Integrations\Nodes\Cast;

/** Super admins' switches for each messaging channel: every status change is recorded, audited and alerted, and opening one tells the people who asked. */
final readonly class ChannelSettings
{
    public function __construct(private AdminAudit $audit, private SecurityAlerter $alerter, private SendNotification $send) {}

    /**
     * List every channel with its status and use.
     *
     * @return list<array<string, mixed>>
     */
    public function overview(): array
    {
        $settings = ChannelSetting::query()->get()->keyBy(fn (ChannelSetting $setting): string => $setting->kind->value);

        return array_map(fn (ChannelKind $kind): array => [
            'kind' => $kind->value,
            'label' => $kind->label(),
            'status' => ($settings->get($kind->value)->status ?? ChannelStatus::Enabled)->value,
            'message' => $settings->get($kind->value)?->message,
            'auto_pause' => $settings->get($kind->value)->auto_pause ?? false,
            'scheduled_status' => $settings->get($kind->value)?->scheduled_status,
            'scheduled_for' => $settings->get($kind->value)?->scheduled_for,
            'show_launch_date' => $settings->get($kind->value)->show_launch_date ?? false,
            'allowed_plan_ids' => $settings->get($kind->value)?->allowed_plan_ids,
            'tagline' => $settings->get($kind->value)?->tagline,
            'planned' => $settings->get($kind->value)->planned ?? [],
            'badge' => $settings->get($kind->value)?->badge?->value,
            'badge_until' => $settings->get($kind->value)?->badge_until,
            'sort_order' => $settings->get($kind->value)?->sort_order,
            ...$this->impact($kind),
        ], ChannelKind::cases());
    }

    /**
     * Count what a channel's status reaches: accounts and workspaces on it, beta workspaces, people waiting, and recent messages.
     *
     * @return array{accounts: int, workspaces: int, beta_workspaces: int, waiting: int, messages_last_7_days: int}
     */
    public function impact(ChannelKind $kind): array
    {
        $accounts = ChannelAccount::query()->where('kind', $kind);

        return [
            'accounts' => (clone $accounts)->count(),
            'workspaces' => (clone $accounts)->distinct()->count('workspace_id'),
            'beta_workspaces' => ChannelBetaWorkspace::query()->where('kind', $kind->value)->count(),
            'waiting' => ChannelInterest::query()->where('kind', $kind->value)->whereNull('notified_at')->count(),
            'messages_last_7_days' => ChannelMessage::query()->whereIn('account_id', (clone $accounts)->select('id'))->where('created_at', '>=', now()->subDays(7))->count(),
        ];
    }

    /** Change a channel's status or note; opening it tells everyone waiting. */
    public function change(SuperAdmin $actor, ChannelKind $kind, ChannelStatus $status, ?string $message, string $reason): ChannelSetting
    {
        $from = $this->settingStatus($kind);
        $setting = $this->apply($kind, $status, $message, $reason, $actor);
        $this->audit->record($actor, 'system.channel.updated', $setting, ['status' => $from->value], ['status' => $status->value, 'message' => $message], $reason);

        return $setting;
    }

    /**
     * Set what a channel does by itself: go into maintenance when its messages keep failing, open at a set time, and cap agents' monthly credits by default.
     *
     * @param  array{auto_pause?: bool, scheduled_status?: ?string, scheduled_for?: ?string, show_launch_date?: bool, default_monthly_credits?: ?int, launch_changelog_entry_id?: ?string}  $changes
     */
    public function plan(SuperAdmin $actor, ChannelKind $kind, array $changes): ChannelSetting
    {
        $setting = ChannelSetting::query()->firstOrNew(['kind' => $kind->value]);
        $before = $setting->only(array_keys($changes));

        if (array_key_exists('scheduled_status', $changes)) {
            $changes['scheduled_by'] = $changes['scheduled_status'] === null ? null : $actor->id;
        }

        $setting->fill($changes)->save();
        $this->audit->record($actor, 'system.channel.planned', $setting, $before, $setting->only(array_keys($changes)));

        return $setting;
    }

    /**
     * Change how a channel is listed in the app and which plans may use it.
     *
     * @param  array<string, mixed>  $changes
     */
    public function list(SuperAdmin $actor, ChannelKind $kind, array $changes): ChannelSetting
    {
        $setting = ChannelSetting::query()->firstOrNew(['kind' => $kind->value]);
        $before = $setting->only(array_keys($changes));

        $setting->fill($changes)->save();
        $this->audit->record($actor, 'system.channel.listed', $setting, $before, $setting->only(array_keys($changes)));

        return $setting;
    }

    /** Put a channel in a status, recording it and telling everyone waiting when it opens; by an admin, or by itself. */
    public function apply(ChannelKind $kind, ChannelStatus $status, ?string $message, string $reason, ?SuperAdmin $actor, bool $bySystem = false): ChannelSetting
    {
        $setting = ChannelSetting::query()->firstOrNew(['kind' => $kind->value]);
        $from = $setting->exists ? $setting->status : ChannelStatus::Enabled;
        $setting->fill(['status' => $status, 'message' => $message, 'paused_by_system' => $bySystem])->save();

        if ($from !== $status) {
            ChannelStatusChange::query()->create(['kind' => $kind->value, 'from_status' => $from->value, 'to_status' => $status->value, 'reason' => $reason, 'super_admin_id' => $actor?->id]);
            $this->alerter->raise('channel_status_changed', "{$kind->label()} is now {$status->value}: {$reason}", ['by' => $actor->email ?? 'system']);

            if (in_array($status, [ChannelStatus::Enabled, ChannelStatus::Beta], true)) {
                $this->notifyWaiting($kind, $status);
            }

            $wasPaused = in_array($from, [ChannelStatus::Maintenance, ChannelStatus::Disabled], true);
            $isPaused = in_array($status, [ChannelStatus::Maintenance, ChannelStatus::Disabled], true);

            if ($wasPaused !== $isPaused) {
                dispatch(new TellChannelUsersJob($kind, $isPaused, $message));
            }
        }

        return $setting;
    }

    /** Tell the people waiting on a channel that it opened, to them; in beta only those whose workspace is in it. */
    public function notifyWaiting(ChannelKind $kind, ChannelStatus $status): int
    {
        $beta = ChannelBetaWorkspace::query()->where('kind', $kind->value)->pluck('workspace_id')->all();
        $told = 0;

        foreach (ChannelInterest::query()->where('kind', $kind->value)->whereNull('notified_at')->get() as $interest) {
            $workspaceId = Cast::string($interest->getAttribute('workspace_id'));

            if ($status === ChannelStatus::Beta && ! in_array($workspaceId, $beta, true)) {
                continue;
            }

            $user = User::query()->find($interest->getAttribute('user_id'));

            if ($user instanceof User) {
                $this->send->handle([$user], new ChannelOpened($kind, $workspaceId));
                $told++;
            }

            $interest->update(['notified_at' => now()]);
        }

        return $told;
    }

    /** Let a workspace into a channel's beta. */
    public function addBeta(SuperAdmin $actor, ChannelKind $kind, string $workspaceId): void
    {
        $row = ChannelBetaWorkspace::query()->firstOrCreate(['kind' => $kind->value, 'workspace_id' => $workspaceId]);
        $this->audit->record($actor, 'system.channel.beta_added', $row, null, ['kind' => $kind->value, 'workspace_id' => $workspaceId]);

        if ($this->settingStatus($kind) === ChannelStatus::Beta) {
            $this->notifyWaiting($kind, ChannelStatus::Beta);
        }
    }

    /** Take a workspace out of a channel's beta. */
    public function removeBeta(SuperAdmin $actor, ChannelKind $kind, string $workspaceId): void
    {
        ChannelBetaWorkspace::query()->where('kind', $kind->value)->where('workspace_id', $workspaceId)->delete();
        $this->audit->record($actor, 'system.channel.beta_removed', null, ['kind' => $kind->value, 'workspace_id' => $workspaceId]);
    }

    /** Get a channel's stored status. */
    private function settingStatus(ChannelKind $kind): ChannelStatus
    {
        return ChannelSetting::query()->where('kind', $kind->value)->first()->status ?? ChannelStatus::Enabled;
    }
}
