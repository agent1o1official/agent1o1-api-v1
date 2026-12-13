<?php

declare(strict_types=1);

namespace App\Services\Admin\Intelligence;

use App\Enums\Ai\ModelPriceStatus;
use App\Models\Admin\AdminRecommendation;
use App\Models\Admin\SuperAdmin;
use App\Models\Ai\ModelPrice;
use App\Models\Ai\ModelRoute;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Integrations\Nodes\Cast;

/**
 * Suggestions worked out from the data: customers who cost more than they pay, prices nobody verified, routes that keep failing, workspaces about to run dry.
 *
 * Each has a fingerprint, so refreshing updates rather than repeats it, and
 * a dismissed one stays dismissed.
 */
final readonly class Recommendations
{
    public function __construct(private Risks $risks, private Forecasts $forecasts, private AdminAudit $audit) {}

    /** Work them out again, getting how many are open. */
    public function refresh(): int
    {
        foreach ($this->risks->list('margin-at-risk') as $customer) {
            $this->put('margin:'.Cast::string($customer['workspace_id']), 'margin', 'Workspace '.Cast::string($customer['name'] ?? $customer['workspace_id']).' costs more in AI than it pays', 'Over 30 days it cost '.Cast::int($customer['ai_cost_cents']).' cents in AI against '.Cast::int($customer['revenue_cents']).' cents of revenue. Consider a plan change, a limit, or reaching out.', $customer);
        }

        foreach (ModelPrice::query()->where('status', '!=', ModelPriceStatus::Verified)->get() as $price) {
            $this->put("price:{$price->provider}:{$price->model_id}", 'price', "Verify the price of {$price->provider} {$price->model_id}", 'Charges use this price, but nobody has confirmed it against the provider\'s list.', ['provider' => $price->provider, 'model_id' => $price->model_id]);
        }

        foreach (ModelRoute::query()->where('failure_count', '>=', 5)->where('is_enabled', true)->get() as $route) {
            $this->put('route:'.$route->id, 'route', 'A model route keeps failing: '.Cast::string($route->getAttribute('execution_provider')).' '.Cast::string($route->getAttribute('execution_model_id')), Cast::int($route->getAttribute('failure_count')).' failures. Check its provider, or turn the route off.', ['route_id' => $route->id]);
        }

        foreach ($this->forecasts->creditRunOut(3) as $workspace) {
            $this->put('credits:'.$workspace['workspace_id'], 'credits', "{$workspace['name']} runs out of credits in about {$workspace['days_left']} days", 'At its recent rate. A heads-up or an upgrade offer may help.', $workspace);
        }

        return AdminRecommendation::query()->where('status', 'open')->count();
    }

    /** Dismiss or mark one done. */
    public function decide(SuperAdmin $actor, AdminRecommendation $recommendation, string $status): AdminRecommendation
    {
        $recommendation->update(['status' => $status, 'decided_by' => $actor->id, 'decided_at' => now()]);
        $this->audit->record($actor, "intelligence.recommendation.{$status}", $recommendation, null, ['title' => $recommendation->getAttribute('title')]);

        return $recommendation;
    }

    /**
     * Save one, keeping a decision already made.
     *
     * @param  array<string, mixed>  $data
     */
    private function put(string $fingerprint, string $kind, string $title, string $detail, array $data): void
    {
        $existing = AdminRecommendation::query()->where('fingerprint', $fingerprint)->first();

        if ($existing instanceof AdminRecommendation) {
            $existing->update(['title' => $title, 'detail' => $detail, 'data' => $data, 'last_seen_at' => now()]);

            return;
        }

        AdminRecommendation::query()->create(['fingerprint' => $fingerprint, 'kind' => $kind, 'title' => $title, 'detail' => $detail, 'data' => $data, 'status' => 'open', 'last_seen_at' => now()]);
    }
}
