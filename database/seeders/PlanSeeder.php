<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Billing\Plan;
use Illuminate\Database\Seeder;

/** Create the plan catalogue: Free, Starter, Pro and Business. */
class PlanSeeder extends Seeder
{
    /**
     * Create each plan that doesn't exist yet; plans already there are left alone, so admin edits survive.
     */
    public function run(): void
    {
        foreach ($this->plans() as $sortOrder => $plan) {
            Plan::query()->firstOrCreate(['slug' => $plan['slug']], [...$plan, 'sort_order' => $sortOrder]);
        }
    }

    /**
     * Get the plans, with prices in cents and -1 for an unlimited limit.
     *
     * @return list<array<string, mixed>>
     */
    private function plans(): array
    {
        return [
            [
                'name' => 'Free',
                'slug' => 'free',
                'description' => 'Get started with a small monthly credit allowance.',
                'price_monthly' => 0,
                'price_quarterly' => 0,
                'price_yearly' => 0,
                'price_lifetime' => 0,
                'credits_monthly' => 100,
                'tier' => 1,
                'limits' => ['workflows' => 3, 'agents' => 1, 'members' => 2, 'pages' => 3, 'active_triggers' => 2, 'min_poll_interval_minutes' => 15, 'ai_cost_daily_usd' => 0.20, 'ai_cost_weekly_usd' => 0.50, 'max_concurrent_runs' => 1, 'max_run_credits' => 25],
                'features' => [],
                'stripe_product_id' => null,
                'stripe_price_id_monthly' => null,
                'stripe_price_id_quarterly' => null,
                'stripe_price_id_yearly' => null,
                'stripe_price_id_lifetime' => null,
                'razorpay_plan_id_monthly' => null,
                'razorpay_plan_id_quarterly' => null,
                'razorpay_plan_id_yearly' => null,
                'enabled_intervals' => [],
                'trial_days' => 0,
            ],
            [
                'name' => 'Starter',
                'slug' => 'starter',
                'description' => 'For small teams automating their first workflows.',
                'price_monthly' => 2900,
                'price_quarterly' => 8200,
                'price_yearly' => 29900,
                'price_lifetime' => 49000,
                'credits_monthly' => 4500,
                'tier' => 2,
                'limits' => ['workflows' => 25, 'agents' => 10, 'members' => 5, 'pages' => 25, 'active_triggers' => 25, 'min_poll_interval_minutes' => 5, 'trial_credits' => 1000, 'ai_cost_daily_usd' => 5, 'ai_cost_weekly_usd' => 15, 'max_concurrent_runs' => 3, 'max_run_credits' => 500],
                'features' => ['git_sync' => true, 'workflow_approvals' => true, 'public_pages' => true, 'credit_packs' => true, 'credit_overage' => true],
                'stripe_product_id' => config('billing.stripe_plan_ids.STRIPE_PLAN_STARTER_PRODUCT_ID'),
                'stripe_price_id_monthly' => config('billing.stripe_plan_ids.STRIPE_PLAN_STARTER_MONTHLY_PRICE_ID'),
                'stripe_price_id_quarterly' => config('billing.stripe_plan_ids.STRIPE_PLAN_STARTER_QUARTERLY_PRICE_ID'),
                'stripe_price_id_yearly' => config('billing.stripe_plan_ids.STRIPE_PLAN_STARTER_YEARLY_PRICE_ID'),
                'stripe_price_id_lifetime' => config('billing.stripe_plan_ids.STRIPE_PLAN_STARTER_LIFETIME_PRICE_ID'),
                'razorpay_plan_id_monthly' => config('billing.razorpay_plan_ids.RAZORPAY_PLAN_STARTER_MONTHLY_ID'),
                'razorpay_plan_id_quarterly' => config('billing.razorpay_plan_ids.RAZORPAY_PLAN_STARTER_QUARTERLY_ID'),
                'razorpay_plan_id_yearly' => config('billing.razorpay_plan_ids.RAZORPAY_PLAN_STARTER_YEARLY_ID'),
                'enabled_intervals' => ['monthly', 'quarterly', 'yearly'],
                'trial_days' => 14,
            ],
            [
                'name' => 'Pro',
                'slug' => 'pro',
                'description' => 'Unlimited workflows and agents for scaling teams.',
                'price_monthly' => 9900,
                'price_quarterly' => 27900,
                'price_yearly' => 99000,
                'price_lifetime' => 149000,
                'credits_monthly' => 15000,
                'tier' => 3,
                'limits' => ['workflows' => -1, 'agents' => -1, 'members' => -1, 'pages' => -1, 'active_triggers' => -1, 'min_poll_interval_minutes' => 1, 'trial_credits' => 2000, 'ai_cost_daily_usd' => 20, 'ai_cost_weekly_usd' => 60, 'max_concurrent_runs' => 10, 'max_run_credits' => 2000, 'credit_rollover_percent' => 10],
                'features' => ['git_sync' => true, 'workflow_approvals' => true, 'public_pages' => true, 'custom_nodes' => true, 'priority_support' => true, 'remove_branding' => true, 'credit_packs' => true, 'credit_overage' => true, 'smart_inbox' => true, 'assistant_sandbox' => true, 'assistant_sms' => true],
                'stripe_product_id' => config('billing.stripe_plan_ids.STRIPE_PLAN_PRO_PRODUCT_ID'),
                'stripe_price_id_monthly' => config('billing.stripe_plan_ids.STRIPE_PLAN_PRO_MONTHLY_PRICE_ID'),
                'stripe_price_id_quarterly' => config('billing.stripe_plan_ids.STRIPE_PLAN_PRO_QUARTERLY_PRICE_ID'),
                'stripe_price_id_yearly' => config('billing.stripe_plan_ids.STRIPE_PLAN_PRO_YEARLY_PRICE_ID'),
                'stripe_price_id_lifetime' => config('billing.stripe_plan_ids.STRIPE_PLAN_PRO_LIFETIME_PRICE_ID'),
                'razorpay_plan_id_monthly' => config('billing.razorpay_plan_ids.RAZORPAY_PLAN_PRO_MONTHLY_ID'),
                'razorpay_plan_id_quarterly' => config('billing.razorpay_plan_ids.RAZORPAY_PLAN_PRO_QUARTERLY_ID'),
                'razorpay_plan_id_yearly' => config('billing.razorpay_plan_ids.RAZORPAY_PLAN_PRO_YEARLY_ID'),
                'enabled_intervals' => ['monthly', 'quarterly', 'yearly'],
                'trial_days' => 14,
            ],
            [
                'name' => 'Business',
                'slug' => 'business',
                'description' => 'Higher limits and more credits for teams running automations at scale.',
                'price_monthly' => 29900,
                'price_quarterly' => 84900,
                'price_yearly' => 299000,
                'price_lifetime' => 0,
                'credits_monthly' => 46000,
                'tier' => 4,
                'limits' => ['workflows' => -1, 'agents' => -1, 'members' => -1, 'pages' => -1, 'active_triggers' => -1, 'min_poll_interval_minutes' => 1, 'trial_credits' => 2000, 'ai_cost_daily_usd' => 60, 'ai_cost_weekly_usd' => 180, 'max_concurrent_runs' => 25, 'max_run_credits' => 6000, 'credit_rollover_percent' => 10],
                'features' => ['git_sync' => true, 'workflow_approvals' => true, 'public_pages' => true, 'custom_nodes' => true, 'priority_support' => true, 'remove_branding' => true, 'credit_packs' => true, 'credit_overage' => true, 'smart_inbox' => true, 'assistant_sandbox' => true, 'assistant_sms' => true],
                'stripe_product_id' => config('billing.stripe_plan_ids.STRIPE_PLAN_BUSINESS_PRODUCT_ID'),
                'stripe_price_id_monthly' => config('billing.stripe_plan_ids.STRIPE_PLAN_BUSINESS_MONTHLY_PRICE_ID'),
                'stripe_price_id_quarterly' => config('billing.stripe_plan_ids.STRIPE_PLAN_BUSINESS_QUARTERLY_PRICE_ID'),
                'stripe_price_id_yearly' => config('billing.stripe_plan_ids.STRIPE_PLAN_BUSINESS_YEARLY_PRICE_ID'),
                'stripe_price_id_lifetime' => null,
                'razorpay_plan_id_monthly' => config('billing.razorpay_plan_ids.RAZORPAY_PLAN_BUSINESS_MONTHLY_ID'),
                'razorpay_plan_id_quarterly' => config('billing.razorpay_plan_ids.RAZORPAY_PLAN_BUSINESS_QUARTERLY_ID'),
                'razorpay_plan_id_yearly' => config('billing.razorpay_plan_ids.RAZORPAY_PLAN_BUSINESS_YEARLY_ID'),
                'enabled_intervals' => ['monthly', 'quarterly', 'yearly'],
                'trial_days' => 0,
            ],
        ];
    }
}
