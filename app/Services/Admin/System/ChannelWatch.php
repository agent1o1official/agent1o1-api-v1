<?php

declare(strict_types=1);

namespace App\Services\Admin\System;

use App\Enums\Channels\ChannelKind;
use App\Enums\Channels\ChannelMessageStatus;
use App\Enums\Channels\ChannelStatus;
use App\Enums\Channels\MessageDirection;
use App\Models\Admin\SuperAdmin;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelMessage;
use App\Models\Channels\ChannelSetting;
use App\Models\Channels\ChannelStatusChange;
use App\Models\Notifications\ChangelogEntry;

/**
 * Change channels without a person: open one when its launch is due, put one whose messages keep failing in maintenance, and bring it back once they go through.
 *
 * Only a channel it paused itself comes back by itself.
 */
final readonly class ChannelWatch
{
    public function __construct(private ChannelSettings $settings) {}

    /** Launch the channels due now, publishing each one's changelog entry, getting how many. */
    public function launchDue(): int
    {
        $due = ChannelSetting::query()->whereNotNull('scheduled_status')->where('scheduled_for', '<=', now())->get();

        foreach ($due as $setting) {
            $status = ChannelStatus::tryFrom((string) $setting->scheduled_status) ?? ChannelStatus::Enabled;
            $admin = $setting->scheduled_by === null ? null : SuperAdmin::query()->find($setting->scheduled_by);
            $entryId = $setting->launch_changelog_entry_id;
            $setting->update(['scheduled_status' => null, 'scheduled_for' => null, 'scheduled_by' => null, 'launch_changelog_entry_id' => null]);
            $this->settings->apply($setting->kind, $status, $setting->message, 'Scheduled launch', $admin);

            if ($entryId !== null) {
                ChangelogEntry::query()->whereKey($entryId)->where('status', '!=', 'published')->update(['status' => 'published', 'published_at' => now(), 'scheduled_for' => null]);
            }
        }

        return $due->count();
    }

    /** Put channels whose messages keep failing in maintenance, getting how many. */
    public function pauseFailing(): int
    {
        $paused = 0;

        foreach (ChannelSetting::query()->where('auto_pause', true)->whereIn('status', [ChannelStatus::Enabled, ChannelStatus::Beta])->get() as $setting) {
            [$total, $rate] = $this->failures($setting->kind);

            if ($total >= config()->integer('channels.auto_pause.min_messages') && $rate > config()->float('channels.auto_pause.failure_rate')) {
                $this->settings->apply($setting->kind, ChannelStatus::Maintenance, 'Messages are failing at the moment. We are on it.', sprintf('Paused by itself: %d%% of %d messages failed', (int) round($rate * 100), $total), null, bySystem: true);
                $paused++;
            }
        }

        return $paused;
    }

    /** Bring back the channels it paused once their messages stopped failing, getting how many. */
    public function bringBack(): int
    {
        $back = 0;

        foreach (ChannelSetting::query()->where('paused_by_system', true)->where('status', ChannelStatus::Maintenance)->get() as $setting) {
            [, $rate] = $this->failures($setting->kind);

            if ($rate <= config()->float('channels.auto_pause.failure_rate')) {
                $before = ChannelStatusChange::query()->where('kind', $setting->kind->value)->where('to_status', ChannelStatus::Maintenance->value)->latest()->value('from_status');
                $this->settings->apply($setting->kind, ChannelStatus::tryFrom(is_string($before) ? $before : '') ?? ChannelStatus::Enabled, null, 'Messages go through again', null);
                $back++;
            }
        }

        return $back;
    }

    /**
     * Count a channel's recent outgoing messages and the share that failed.
     *
     * @return array{0: int, 1: float}
     */
    private function failures(ChannelKind $kind): array
    {
        $messages = ChannelMessage::query()->whereIn('account_id', ChannelAccount::query()->where('kind', $kind)->select('id'))->where('direction', MessageDirection::Outbound)
            ->where('created_at', '>=', now()->subMinutes(config()->integer('channels.auto_pause.window_minutes')));
        $total = (clone $messages)->count();

        return [$total, $total === 0 ? 0.0 : (clone $messages)->where('status', ChannelMessageStatus::Failed)->count() / $total];
    }
}
