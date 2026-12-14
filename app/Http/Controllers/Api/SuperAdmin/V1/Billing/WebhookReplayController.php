<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Billing;

use App\Enums\Billing\PaymentGateway;
use App\Http\Requests\Admin\StepUpRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Billing\WebhookReplays;
use Illuminate\Http\JsonResponse;

/** Replay a Stripe event billing missed. */
final readonly class WebhookReplayController
{
    public function __construct(private WebhookReplays $replays) {}

    /** Replay it. */
    public function store(StepUpRequest $request, string $eventId): JsonResponse
    {
        return ApiResponse::success($this->replays->replay($request->admin(), $eventId, $request->reason(), PaymentGateway::tryFrom($request->string('gateway', 'stripe')->toString()) ?? PaymentGateway::Stripe), 'Event replayed.');
    }
}
