<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Alerts;

use App\Enums\Admin\AlertStatus;
use App\Http\Requests\Admin\AlertRuleRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\AlertRule;
use App\Services\Admin\Alerts\AlertRules;
use App\Services\Admin\Audit\AdminAudit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/** List alert rules and change one. */
final readonly class AlertRuleController
{
    public function __construct(private AlertRules $rules, private AdminAudit $audit) {}

    /** List them, making the built-in ones on first look. */
    public function index(): JsonResponse
    {
        $this->rules->sync();

        return ApiResponse::success(AlertRule::query()->withCount(['events as open_events_count' => fn (Builder $query): Builder => $query->where('status', '!=', AlertStatus::Resolved)])->orderBy('key')->get()->toArray());
    }

    /** Change one; thresholds given are merged into its own. */
    public function update(AlertRuleRequest $request, AlertRule $rule): JsonResponse
    {
        $changes = $request->changes();

        if (isset($changes['config']) && is_array($changes['config'])) {
            $changes['config'] = [...$rule->config, ...$changes['config']];
        }

        $original = $rule->getAttributes();
        $rule->update($changes);
        $this->audit->recordChanges($request->admin(), 'alerts.rule.updated', $rule, $original);

        return ApiResponse::success($rule->toArray());
    }
}
