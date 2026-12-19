<?php

declare(strict_types=1);

namespace App\Services\Admin\System;

use App\Enums\Billing\PaymentGateway;
use App\Enums\Notifications\DeliveryStatus;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelMessage;
use App\Models\Notifications\MailDelivery;
use App\Models\Notifications\NotificationChannel;
use App\Models\Notifications\NotificationDelivery;
use App\Services\Billing\Payments\PaymentManager;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Facades\DB;
use Laravel\Horizon\Contracts\JobRepository;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Laravel\Horizon\Contracts\MetricsRepository;
use Throwable;

/** Read-only views of the platform's moving parts: which outside services are set up, Horizon, notification delivery and channel traffic. */
final readonly class OperationsHealth
{
    public function __construct(private PaymentManager $payments) {}

    /**
     * Say which outside services are set up, without touching them.
     *
     * @return list<array{service: string, configured: bool, detail: string}>
     */
    public function services(): array
    {
        $mail = Cast::string(config('mail.default', 'log'));
        $ai = array_keys(array_filter(config()->array('ai.providers', []), fn (mixed $provider): bool => is_array($provider) && ($provider['key'] ?? null) !== null && $provider['key'] !== ''));

        return [
            ['service' => 'mail', 'configured' => ! in_array($mail, ['log', 'array'], true), 'detail' => "Mailer: {$mail}"],
            ['service' => 'stripe', 'configured' => $this->payments->acceptsPayments(PaymentGateway::Stripe), 'detail' => 'Card payments'],
            ['service' => 'razorpay', 'configured' => $this->payments->acceptsPayments(PaymentGateway::Razorpay), 'detail' => 'Payments in India'],
            ['service' => 'queue', 'configured' => Cast::string(config('queue.default', 'sync')) !== 'sync', 'detail' => 'Queue: '.Cast::string(config('queue.default', 'sync'))],
            ['service' => 'broadcasting', 'configured' => ! in_array(Cast::string(config('broadcasting.default', 'null')), ['null', 'log'], true), 'detail' => 'Live updates: '.Cast::string(config('broadcasting.default', 'none'))],
            ['service' => 'storage', 'configured' => true, 'detail' => 'Disk: '.Cast::string(config('filesystems.default', 'local'))],
            ['service' => 'ai', 'configured' => $ai !== [], 'detail' => $ai === [] ? 'No platform AI keys' : 'Keys for '.implode(', ', array_map(strval(...), $ai))],
        ];
    }

    /**
     * Show Horizon's state: masters, whether it is paused, wait times and recent failures.
     *
     * @return array<string, mixed>
     */
    public function horizon(): array
    {
        if (Cast::string(config('queue.default', 'sync')) !== 'redis') {
            return ['applicable' => false, 'message' => 'Horizon runs only on the Redis queue.'];
        }

        try {
            $masters = resolve(MasterSupervisorRepository::class)->all();
            $metrics = resolve(MetricsRepository::class);

            return [
                'applicable' => true,
                'status' => $masters === [] ? 'inactive' : (collect($masters)->every(fn (object $master): bool => ($master->status ?? '') === 'paused') ? 'paused' : 'running'),
                'masters' => count($masters),
                'jobs_per_minute' => $metrics->jobsProcessedPerMinute(),
                'recent_failed' => resolve(JobRepository::class)->countRecentlyFailed(),
                'queues' => $metrics->measuredQueues(),
            ];
        } catch (Throwable $e) {
            return ['applicable' => true, 'status' => 'unreachable', 'message' => $e->getMessage()];
        }
    }

    /**
     * Report notification delivery to chat and webhook channels and by email over the last hours, and the channels that keep failing.
     *
     * @return array<string, mixed>
     */
    public function notifications(int $hours): array
    {
        return [
            'window_hours' => $hours,
            'deliveries' => $this->countByStatus(NotificationDelivery::class, $hours),
            'emails' => $this->countByStatus(MailDelivery::class, $hours),
            'failed_emails' => array_values(MailDelivery::query()->where('status', DeliveryStatus::Failed)->where('created_at', '>=', now()->subHours($hours))->latest()->limit(20)->get()
                ->map(fn (MailDelivery $delivery): array => $delivery->only(['id', 'workspace_id', 'event_key', 'recipient', 'attempts', 'error', 'created_at']))->all()),
            'failing_channels' => array_values(NotificationChannel::query()->where('consecutive_failures', '>', 0)->orderByDesc('consecutive_failures')->limit(50)->get()
                ->map(fn (NotificationChannel $channel): array => $channel->only(['id', 'workspace_id', 'type', 'name', 'consecutive_failures', 'last_failed_at', 'last_error', 'disabled_at']))->all()),
        ];
    }

    /**
     * Report messaging channel traffic over the last hours: messages in and out, failures and the latest errors, per channel.
     *
     * @return list<array<string, mixed>>
     */
    public function channels(int $hours): array
    {
        $rows = DB::table('channel_messages')->join('channel_accounts', 'channel_accounts.id', '=', 'channel_messages.account_id')
            ->where('channel_messages.created_at', '>=', now()->subHours($hours))
            ->selectRaw("channel_accounts.kind as kind, sum(case when channel_messages.direction = 'in' then 1 else 0 end) as inbound, sum(case when channel_messages.direction = 'out' then 1 else 0 end) as outbound, sum(case when channel_messages.status = 'failed' then 1 else 0 end) as failed")
            ->groupBy('channel_accounts.kind')->get()->keyBy('kind');
        $report = [];

        foreach (ChannelAccount::query()->selectRaw('kind, count(*) as accounts')->groupBy('kind')->toBase()->get() as $account) {
            $kind = Cast::string($account->kind ?? '');
            $row = $rows->get($kind);
            $report[] = [
                'kind' => $kind,
                'accounts' => Cast::int($account->accounts ?? 0),
                'inbound' => Cast::int($row->inbound ?? 0),
                'outbound' => Cast::int($row->outbound ?? 0),
                'failed' => Cast::int($row->failed ?? 0),
                'recent_errors' => array_values(ChannelMessage::query()->whereIn('account_id', ChannelAccount::query()->where('kind', $kind)->select('id'))->where('status', 'failed')->latest()->limit(5)->pluck('error')->filter()->map(fn (mixed $error): string => Cast::string($error))->all()),
            ];
        }

        return $report;
    }

    /**
     * Count one kind of delivery over the last hours by status.
     *
     * @param  class-string<NotificationDelivery|MailDelivery>  $model
     *
     * @return array<string, int>
     */
    private function countByStatus(string $model, int $hours): array
    {
        $byStatus = [];

        foreach ($model::query()->where('created_at', '>=', now()->subHours($hours))->selectRaw('status, count(*) as total')->groupBy('status')->toBase()->get() as $row) {
            $byStatus[Cast::string($row->status ?? '')] = Cast::int($row->total ?? 0);
        }

        return $byStatus;
    }
}
