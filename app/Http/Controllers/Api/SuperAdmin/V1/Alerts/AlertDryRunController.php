<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Alerts;

use App\Http\Requests\Admin\AlertRuleRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\AlertRule;
use App\Services\Admin\Alerts\AlertEngine;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\JsonResponse;

/** Try an alert rule: see what it would report now, with changed thresholds when given, without sending or saving anything. */
final readonly class AlertDryRunController
{
    public function __construct(private AlertEngine $engine) {}

    /** Try it. */
    public function store(AlertRuleRequest $request, AlertRule $rule): JsonResponse
    {
        $findings = $this->engine->dryRun($rule->fill(Cast::array($request->safe()->only(['config']))));

        return ApiResponse::success(['would_fire' => $findings !== [], 'findings' => $findings]);
    }
}
