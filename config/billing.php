<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Default Plan
    |--------------------------------------------------------------------------
    |
    | The plan a workspace falls back to when it has no subscription that
    | entitles it to one. A missing or inactive slug means no plan, which
    | reads as unlimited, so a half-seeded install fails open.
    |
    */

    'default_plan' => env('BILLING_DEFAULT_PLAN', 'free'),

    /*
    |--------------------------------------------------------------------------
    | Free Credits
    |--------------------------------------------------------------------------
    |
    | Who receives the free plan's monthly credits. With `one_per_owner`, only
    | the owner's first workspace gets them, and `require_verified_email`
    | waits for a verified address.
    |
    */

    'free_credits' => [
        'one_per_owner' => (bool) env('BILLING_FREE_CREDITS_ONE_PER_OWNER', true),
        'require_verified_email' => (bool) env('BILLING_FREE_CREDITS_REQUIRE_VERIFIED_EMAIL', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Trials
    |--------------------------------------------------------------------------
    |
    | How often a free trial can be started: once per user, once per card, and
    | never on a prepaid card.
    |
    */

    'trials' => [
        'one_per_user' => (bool) env('BILLING_TRIALS_ONE_PER_USER', true),
        'one_per_card' => (bool) env('BILLING_TRIALS_ONE_PER_CARD', true),
        'block_prepaid_cards' => (bool) env('BILLING_TRIALS_BLOCK_PREPAID_CARDS', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Abuse Checks
    |--------------------------------------------------------------------------
    |
    | `enforcement` is "enforce" to apply the free-credit checks, "shadow" to
    | record what they would deny without denying it, or "off".
    | `disposable_domains` lists throwaway email domains.
    |
    */

    'abuse' => [
        'enforcement' => env('FREE_CREDIT_ENFORCEMENT', 'enforce'),
        'max_free_claims_per_network_per_day' => (int) env('BILLING_MAX_FREE_CLAIMS_PER_NETWORK_PER_DAY', 3),
        'block_disposable_email' => (bool) env('BILLING_BLOCK_DISPOSABLE_EMAIL', true),
        'disposable_domains' => [
            'mailinator.com', 'guerrillamail.com', '10minutemail.com', 'tempmail.com', 'temp-mail.org',
            'yopmail.com', 'trashmail.com', 'getnada.com', 'sharklasers.com', 'dispostable.com', 'maildrop.cc',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Reminders
    |--------------------------------------------------------------------------
    |
    | How many days before a trial turns into a charge, or paid time runs out,
    | owners and admins are reminded.
    |
    */

    'reminders' => [
        'trial_days' => (int) env('BILLING_TRIAL_ENDING_WARNING_DAYS', 3),
        'ending_days' => (int) env('BILLING_SUBSCRIPTION_ENDING_WARNING_DAYS', 3),
    ],

    /*
    |--------------------------------------------------------------------------
    | Billing Intervals
    |--------------------------------------------------------------------------
    |
    | Switch a billing interval off for the whole catalogue without editing
    | each plan's enabled_intervals.
    |
    */

    'intervals' => [
        'monthly' => (bool) env('BILLING_INTERVAL_MONTHLY_ENABLED', true),
        'quarterly' => (bool) env('BILLING_INTERVAL_QUARTERLY_ENABLED', true),
        'yearly' => (bool) env('BILLING_INTERVAL_YEARLY_ENABLED', true),
        'lifetime' => (bool) env('BILLING_INTERVAL_LIFETIME_ENABLED', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Overage
    |--------------------------------------------------------------------------
    |
    | A workspace on a plan with credit overage can keep running past zero
    | credits, up to its limit (never above `default_limit`), and is billed
    | after the period ends at `credit_value_usd` per credit. Totals under
    | `minimum_invoice_cents` wait for the next run.
    |
    */

    'overage' => [
        'default_limit' => is_numeric(env('BILLING_OVERAGE_DEFAULT_LIMIT', 1_000_000)) ? (int) env('BILLING_OVERAGE_DEFAULT_LIMIT', 1_000_000) : null,
        'minimum_invoice_cents' => (int) env('BILLING_OVERAGE_MINIMUM_INVOICE_CENTS', 50),

        'credit_value_usd' => (float) env('BILLING_OVERAGE_CREDIT_VALUE_USD', 0.0065),
    ],

    /*
    |--------------------------------------------------------------------------
    | Referral Visits
    |--------------------------------------------------------------------------
    |
    | How many days a referral link visit is kept before it is pruned.
    |
    */

    'referral_visits_keep_days' => (int) env('BILLING_REFERRAL_VISITS_KEEP_DAYS', 90),

    /*
    |--------------------------------------------------------------------------
    | Payment Fees
    |--------------------------------------------------------------------------
    |
    | The share of each payment the card processor keeps, so margins are
    | worked out on revenue net of it.
    |
    */

    'payment_fee_rate' => (float) env('BILLING_PAYMENT_FEE_RATE', 0.03),

    /*
    |--------------------------------------------------------------------------
    | Margin Floor
    |--------------------------------------------------------------------------
    |
    | A plan, price or pack whose net price leaves less than `rate` after what
    | its credits can cost is refused; a lifetime price is spread over
    | `lifetime_months`. `billing:margin-check` reports anything on sale below
    | it.
    |
    */

    'margin_floor' => [
        'enabled' => (bool) env('BILLING_MARGIN_FLOOR_ENABLED', true),
        'rate' => (float) env('BILLING_MARGIN_FLOOR_RATE', 0.3),
        'lifetime_months' => (int) env('BILLING_MARGIN_LIFETIME_MONTHS', 36),
    ],

    /*
    |--------------------------------------------------------------------------
    | Credit Notifications
    |--------------------------------------------------------------------------
    |
    | Owners and admins are emailed when a period's allowance passes each
    | threshold (in percent), and when the workspace runs out of credits.
    |
    */

    'credit_notifications' => [
        'default_thresholds' => [75, 90],
        'maximum_thresholds' => (int) env('BILLING_CREDIT_NOTIFICATION_MAX_THRESHOLDS', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Credit Value
    |--------------------------------------------------------------------------
    |
    | What one credit costs us, in USD. Spend is measured in credits at this
    | value until the AI area reports provider cost.
    |
    */

    'credit_value_usd' => (float) env('BILLING_CREDIT_VALUE_USD', 0.005),

    /*
    |--------------------------------------------------------------------------
    | Credit Holds
    |--------------------------------------------------------------------------
    |
    | Credits held while an assistant reply or an AI call is running, so the
    | balance check sees work in flight. A hold expires after
    | `expire_after_minutes`.
    |
    */

    'holds' => [
        'assistant_reply' => (int) env('BILLING_HOLD_ASSISTANT_REPLY', 15),
        'ai_call' => (int) env('BILLING_HOLD_AI_CALL', 5),
        'expire_after_minutes' => (int) env('BILLING_HOLD_EXPIRES_MINUTES', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | AI Cost Guardrails
    |--------------------------------------------------------------------------
    |
    | `kill_switch` is "off", "free_and_trial" or "everyone". The free tier
    | budget caps what free and trial credits may cost in a day; the platform
    | budget pauses free and trial usage when reached, and everyone at
    | `platform_hard_stop_ratio` times the budget.
    |
    */

    'guardrails' => [
        'enabled' => (bool) env('BILLING_GUARDRAILS_ENABLED', true),
        'free_tier_daily_budget_usd' => is_numeric(env('FREE_TIER_DAILY_BUDGET_USD')) ? (float) env('FREE_TIER_DAILY_BUDGET_USD') : null,
        'kill_switch' => env('BILLING_KILL_SWITCH', 'off'),
        'platform_daily_budget_usd' => is_numeric(env('PLATFORM_DAILY_AI_BUDGET_USD')) ? (float) env('PLATFORM_DAILY_AI_BUDGET_USD') : null,
        'platform_hard_stop_ratio' => (float) env('PLATFORM_AI_HARD_STOP_RATIO', 1.5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Cancellation Offers
    |--------------------------------------------------------------------------
    |
    | A monthly subscriber cancelling because of price is offered
    | `discount_percent` off for `discount_months`, at most once per
    | `offer_cooldown_months`. Set the percent to 0 to never offer it.
    |
    */

    'cancellation' => [
        'discount_percent' => (int) env('BILLING_CANCELLATION_DISCOUNT_PERCENT', 5),
        'discount_months' => (int) env('BILLING_CANCELLATION_DISCOUNT_MONTHS', 3),
        'offer_cooldown_months' => (int) env('BILLING_CANCELLATION_OFFER_COOLDOWN_MONTHS', 12),
    ],

    /*
    |--------------------------------------------------------------------------
    | Stripe Plan IDs
    |--------------------------------------------------------------------------
    |
    | The Stripe prices and products behind each paid plan, read by PlanSeeder
    | when it creates the plans. They live here because env() returns null
    | once the config is cached.
    |
    */

    'stripe_plan_ids' => [
        'STRIPE_PLAN_BUSINESS_MONTHLY_PRICE_ID' => env('STRIPE_PLAN_BUSINESS_MONTHLY_PRICE_ID'),
        'STRIPE_PLAN_BUSINESS_PRODUCT_ID' => env('STRIPE_PLAN_BUSINESS_PRODUCT_ID'),
        'STRIPE_PLAN_BUSINESS_QUARTERLY_PRICE_ID' => env('STRIPE_PLAN_BUSINESS_QUARTERLY_PRICE_ID'),
        'STRIPE_PLAN_BUSINESS_YEARLY_PRICE_ID' => env('STRIPE_PLAN_BUSINESS_YEARLY_PRICE_ID'),
        'STRIPE_PLAN_PRO_LIFETIME_PRICE_ID' => env('STRIPE_PLAN_PRO_LIFETIME_PRICE_ID'),
        'STRIPE_PLAN_PRO_MONTHLY_PRICE_ID' => env('STRIPE_PLAN_PRO_MONTHLY_PRICE_ID'),
        'STRIPE_PLAN_PRO_PRODUCT_ID' => env('STRIPE_PLAN_PRO_PRODUCT_ID'),
        'STRIPE_PLAN_PRO_QUARTERLY_PRICE_ID' => env('STRIPE_PLAN_PRO_QUARTERLY_PRICE_ID'),
        'STRIPE_PLAN_PRO_YEARLY_PRICE_ID' => env('STRIPE_PLAN_PRO_YEARLY_PRICE_ID'),
        'STRIPE_PLAN_STARTER_LIFETIME_PRICE_ID' => env('STRIPE_PLAN_STARTER_LIFETIME_PRICE_ID'),
        'STRIPE_PLAN_STARTER_MONTHLY_PRICE_ID' => env('STRIPE_PLAN_STARTER_MONTHLY_PRICE_ID'),
        'STRIPE_PLAN_STARTER_PRODUCT_ID' => env('STRIPE_PLAN_STARTER_PRODUCT_ID'),
        'STRIPE_PLAN_STARTER_QUARTERLY_PRICE_ID' => env('STRIPE_PLAN_STARTER_QUARTERLY_PRICE_ID'),
        'STRIPE_PLAN_STARTER_YEARLY_PRICE_ID' => env('STRIPE_PLAN_STARTER_YEARLY_PRICE_ID'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Razorpay Plan IDs
    |--------------------------------------------------------------------------
    |
    | The Razorpay Plan behind each paid plan's recurring intervals. Create
    | each in the Razorpay dashboard with the same amount and currency as the
    | plan's price. A lifetime purchase needs none: Razorpay charges it as a
    | plain order.
    |
    */

    'razorpay_plan_ids' => [
        'RAZORPAY_PLAN_BUSINESS_MONTHLY_ID' => env('RAZORPAY_PLAN_BUSINESS_MONTHLY_ID'),
        'RAZORPAY_PLAN_BUSINESS_QUARTERLY_ID' => env('RAZORPAY_PLAN_BUSINESS_QUARTERLY_ID'),
        'RAZORPAY_PLAN_BUSINESS_YEARLY_ID' => env('RAZORPAY_PLAN_BUSINESS_YEARLY_ID'),
        'RAZORPAY_PLAN_PRO_MONTHLY_ID' => env('RAZORPAY_PLAN_PRO_MONTHLY_ID'),
        'RAZORPAY_PLAN_PRO_QUARTERLY_ID' => env('RAZORPAY_PLAN_PRO_QUARTERLY_ID'),
        'RAZORPAY_PLAN_PRO_YEARLY_ID' => env('RAZORPAY_PLAN_PRO_YEARLY_ID'),
        'RAZORPAY_PLAN_STARTER_MONTHLY_ID' => env('RAZORPAY_PLAN_STARTER_MONTHLY_ID'),
        'RAZORPAY_PLAN_STARTER_QUARTERLY_ID' => env('RAZORPAY_PLAN_STARTER_QUARTERLY_ID'),
        'RAZORPAY_PLAN_STARTER_YEARLY_ID' => env('RAZORPAY_PLAN_STARTER_YEARLY_ID'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Node Costs
    |--------------------------------------------------------------------------
    |
    | Credits a workflow step costs on top of any model it calls, for steps
    | with a real cost of their own: sandboxes, image generation, search and
    | enrichment APIs.
    |
    */

    'node_costs' => [
        'run_code' => (int) env('BILLING_NODE_COST_RUN_CODE', 3),
        'agent' => (int) env('BILLING_NODE_COST_AGENT', 3),
        'ai_image' => (int) env('BILLING_NODE_COST_AI_IMAGE', 10),
        'ai_speech' => (int) env('BILLING_NODE_COST_AI_SPEECH', 3),
        'ai_transcribe' => (int) env('BILLING_NODE_COST_AI_TRANSCRIBE', 3),
        'web_scrape' => (int) env('BILLING_NODE_COST_WEB_SCRAPE', 1),
        'page_to_markdown' => (int) env('BILLING_NODE_COST_PAGE_TO_MARKDOWN', 1),
        'brave_search_web' => (int) env('BILLING_NODE_COST_SEARCH', 1),
        'brave_search_news' => (int) env('BILLING_NODE_COST_SEARCH', 1),
        'tavily_search' => (int) env('BILLING_NODE_COST_SEARCH', 1),
        'tavily_extract' => (int) env('BILLING_NODE_COST_SEARCH_EXTRACT', 2),
        'hunter_domain_search' => (int) env('BILLING_NODE_COST_ENRICHMENT', 2),
        'hunter_find_email' => (int) env('BILLING_NODE_COST_ENRICHMENT', 2),
        'hunter_verify_email' => (int) env('BILLING_NODE_COST_ENRICHMENT', 2),
        'hunter_find_company' => (int) env('BILLING_NODE_COST_ENRICHMENT', 2),
        'apollo_enrich_person' => (int) env('BILLING_NODE_COST_ENRICHMENT', 2),
        'apollo_enrich_company' => (int) env('BILLING_NODE_COST_ENRICHMENT', 2),
        'google_maps_search_places' => (int) env('BILLING_NODE_COST_MAPS', 1),
        'google_maps_get_place' => (int) env('BILLING_NODE_COST_MAPS', 1),
        'google_maps_geocode' => (int) env('BILLING_NODE_COST_MAPS', 1),
    ],

    /*
    |--------------------------------------------------------------------------
    | Model Access
    |--------------------------------------------------------------------------
    |
    | The cheapest plan that may use a model of each cost tier, unless the
    | model names its own minimum plan. Tiers not listed are open to every
    | plan.
    |
    */

    'model_access' => [
        'min_plan_by_cost_tier' => [
            2 => env('BILLING_MIN_PLAN_COST_TIER_2', 'starter'),
            3 => env('BILLING_MIN_PLAN_COST_TIER_3', 'pro'),
        ],
    ],

];
