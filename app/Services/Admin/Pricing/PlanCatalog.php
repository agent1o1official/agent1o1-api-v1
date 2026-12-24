<?php

declare(strict_types=1);

namespace App\Services\Admin\Pricing;

use App\Exceptions\Admin\AdminRefused;
use App\Models\Admin\SuperAdmin;
use App\Models\Billing\Plan;
use App\Models\Billing\PlanGrant;
use App\Models\Billing\Subscription;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Make, change, order and retire plans; prices go through PlanPrices, so the gateways stay in step. */
final readonly class PlanCatalog
{
    /** The fields changed here; prices and gateway ids are not among them. */
    public const array FIELDS = ['name', 'slug', 'description', 'tier', 'credits_monthly', 'limits', 'features', 'enabled_intervals', 'trial_days', 'badge', 'is_public'];

    public function __construct(private AdminAudit $audit, private MarginFloor $marginFloor) {}

    /**
     * Make a plan, switched off until it is turned on.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AdminRefused
     */
    public function create(SuperAdmin $actor, array $data): Plan
    {
        return DB::transaction(function () use ($actor, $data): Plan {
            $plan = $this->insert($actor, $data);
            $this->marginFloor->guardPlan($plan->refresh(), []);

            return $plan;
        });
    }

    /**
     * Change a plan's details.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AdminRefused
     */
    public function update(SuperAdmin $actor, Plan $plan, array $data, ?string $reason = null): Plan
    {
        $changes = array_intersect_key($data, array_flip(self::FIELDS));

        if (array_key_exists('slug', $changes) && $changes['slug'] !== $plan->slug) {
            $this->guardDefault($plan, 'renamed');
        }

        $this->marginFloor->guardPlan($plan, $changes);
        $original = $plan->getAttributes();
        $plan->update($changes);
        $this->audit->recordChanges($actor, 'pricing.plan.updated', $plan, $original, $reason);

        return $plan;
    }

    /**
     * Insert a new plan and audit it.
     *
     * @param  array<string, mixed>  $data
     */
    private function insert(SuperAdmin $actor, array $data): Plan
    {
        $plan = Plan::query()->create([
            'limits' => [],
            'features' => [],
            ...array_intersect_key($data, array_flip([...self::FIELDS, 'price_monthly', 'price_quarterly', 'price_yearly', 'price_lifetime'])),
            'is_active' => false,
            'sort_order' => Cast::int(Plan::query()->max('sort_order')) + 1,
        ]);
        $this->audit->record($actor, 'pricing.plan.created', $plan, null, $plan->only([...self::FIELDS, 'price_monthly', 'price_yearly']));

        return $plan;
    }

    /** Copy a plan, without its gateway prices, switched off. */
    public function duplicate(SuperAdmin $actor, Plan $plan): Plan
    {
        $copy = $plan->replicate(['stripe_product_id', 'stripe_price_id_monthly', 'stripe_price_id_quarterly', 'stripe_price_id_yearly', 'stripe_price_id_lifetime', 'razorpay_plan_id_monthly', 'razorpay_plan_id_quarterly', 'razorpay_plan_id_yearly']);
        $copy->fill(['name' => "{$plan->name} (copy)", 'slug' => Str::limit($plan->slug, 40, '').'-'.Str::lower(Str::random(5)), 'is_active' => false, 'archived_at' => null, 'sort_order' => Cast::int(Plan::query()->max('sort_order')) + 1])->save();
        $this->audit->record($actor, 'pricing.plan.duplicated', $copy, null, ['from_plan_id' => $plan->id]);

        return $copy;
    }

    /**
     * Turn a plan on or off for new buyers; people already on it keep it.
     *
     * @throws AdminRefused
     */
    public function setActive(SuperAdmin $actor, Plan $plan, bool $active, string $reason): Plan
    {
        if (! $active) {
            $this->guardDefault($plan, 'taken off sale');
        }

        if ((bool) $plan->getAttribute('is_active') !== $active) {
            $plan->update(['is_active' => $active]);
            $this->audit->record($actor, $active ? 'pricing.plan.activated' : 'pricing.plan.deactivated', $plan, ['is_active' => ! $active], ['is_active' => $active], $reason);
        }

        return $plan;
    }

    /**
     * Archive a plan, which also takes it off sale, or bring it back, still off sale.
     *
     * @throws AdminRefused
     */
    public function setArchived(SuperAdmin $actor, Plan $plan, bool $archived, string $reason): Plan
    {
        if ($archived) {
            $this->guardDefault($plan, 'archived');
        }

        if (($plan->archived_at !== null) !== $archived) {
            $plan->update($archived ? ['archived_at' => now(), 'is_active' => false] : ['archived_at' => null]);
            $this->audit->record($actor, $archived ? 'pricing.plan.archived' : 'pricing.plan.restored', $plan, null, null, $reason);
        }

        return $plan;
    }

    /**
     * Delete a plan nobody ever had; one with history is archived instead.
     *
     * @throws AdminRefused
     */
    public function delete(SuperAdmin $actor, Plan $plan, string $reason): void
    {
        $this->guardDefault($plan, 'deleted');

        if (Subscription::query()->where('plan_id', $plan->id)->exists() || PlanGrant::query()->where('plan_id', $plan->id)->exists()) {
            throw new AdminRefused('This plan has subscribers or grants, so archive it instead.', 409);
        }

        $this->audit->record($actor, 'pricing.plan.deleted', $plan, $plan->only(['name', 'slug']), null, $reason);
        $plan->delete();
    }

    /**
     * Refuse to lose the default plan: without it, workspaces that don't pay would have no limits at all.
     *
     * @throws AdminRefused
     */
    private function guardDefault(Plan $plan, string $change): void
    {
        if ($plan->slug === config('billing.default_plan')) {
            throw new AdminRefused("This is the default plan, which workspaces that don't pay fall back to, so it can't be {$change}.", 409);
        }
    }

    /**
     * Put plans in the order given; plans left out keep their place after them.
     *
     * @param  list<string>  $planIds
     */
    public function reorder(SuperAdmin $actor, array $planIds): void
    {
        DB::transaction(function () use ($planIds): void {
            foreach ($planIds as $position => $id) {
                Plan::query()->whereKey($id)->update(['sort_order' => $position]);
            }
        });
        $this->audit->record($actor, 'pricing.plans.reordered', after: ['order' => $planIds]);
    }
}
