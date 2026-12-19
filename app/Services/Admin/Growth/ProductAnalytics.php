<?php

declare(strict_types=1);

namespace App\Services\Admin\Growth;

use App\Jobs\Admin\CaptureAnalyticsJob;

/** Tell PostHog what people do with the product, when a project token is set; a person is only ever an id there, never a name or an email. */
final readonly class ProductAnalytics
{
    /**
     * Record one thing that happened.
     *
     * @param  array<string, mixed>  $properties
     */
    public function capture(?string $userId, string $event, array $properties = [], ?string $workspaceId = null): void
    {
        if (blank(config('services.posthog.token'))) {
            return;
        }

        dispatch(new CaptureAnalyticsJob($event, $userId ?? ($workspaceId === null ? 'system' : "workspace:{$workspaceId}"), [
            ...$properties,
            ...($userId === null ? ['$process_person_profile' => false] : []),
            ...($workspaceId === null ? [] : ['$groups' => ['workspace' => $workspaceId]]),
        ], now()->toIso8601String()))->afterCommit();
    }
}
