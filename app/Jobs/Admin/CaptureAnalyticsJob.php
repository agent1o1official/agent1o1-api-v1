<?php

declare(strict_types=1);

namespace App\Jobs\Admin;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\Http;

/** Send one event to PostHog. */
#[Backoff([10, 60])]
#[Timeout(15)]
#[Tries(3)]
final class CaptureAnalyticsJob implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<string, mixed>  $properties
     */
    public function __construct(public string $event, public string $distinctId, public array $properties, public string $happenedAt) {}

    /** Send it. */
    public function handle(): void
    {
        Http::timeout(5)->asJson()->post(rtrim(config()->string('services.posthog.host'), '/').'/i/v0/e/', [
            'api_key' => config()->string('services.posthog.token'),
            'event' => $this->event,
            'distinct_id' => $this->distinctId,
            'properties' => $this->properties,
            'timestamp' => $this->happenedAt,
        ])->throw();
    }
}
