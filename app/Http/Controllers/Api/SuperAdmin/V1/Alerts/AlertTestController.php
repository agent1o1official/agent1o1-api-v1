<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Alerts;

use App\Http\Responses\ApiResponse;
use App\Models\Admin\AlertRule;
use App\Services\Admin\Alerts\AlertEngine;
use Illuminate\Http\JsonResponse;

/** Send a test of an alert rule's notification. */
final readonly class AlertTestController
{
    public function __construct(private AlertEngine $engine) {}

    /** Send it. */
    public function store(AlertRule $rule): JsonResponse
    {
        $sent = $this->engine->sendTest($rule);

        return ApiResponse::success(['sent' => $sent], $sent ? 'Test alert sent.' : 'Nothing was sent: no alert recipients are set up.');
    }
}
