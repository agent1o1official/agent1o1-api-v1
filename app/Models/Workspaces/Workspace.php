<?php

declare(strict_types=1);

namespace App\Models\Workspaces;

use App\Enums\Billing\Feature;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Billing\SubscriptionStatus;
use App\Enums\Workspaces\Permission;
use App\Enums\Workspaces\Role;
use App\Models\Auth\ApiKey;
use App\Models\Auth\User;
use App\Models\Billing\BillingCustomer;
use App\Models\Billing\CreditPack;
use App\Models\Billing\Plan;
use App\Models\Billing\PlanGrant;
use App\Models\Billing\Subscription;
use App\Models\Notifications\NotificationChannel;
use App\Models\Notifications\NotificationRoute;
use Carbon\CarbonInterface;
use Database\Factories\Workspaces\WorkspaceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;
use Override;

/**
 * A team's shared space: its members, and everything they build.
 *
 * @property bool $require_publish_approval
 * @property ?list<int> $credit_usage_notification_thresholds
 */
#[Fillable(['name', 'slug', 'avatar', 'timezone', 'owner_id'])]
class Workspace extends Model
{
    /** @use HasFactory<WorkspaceFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * How long a member's role stays cached; every change through `WorkspaceMember` clears it at once.
     */
    private const int ROLE_CACHE_SECONDS = 300;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'avatar' => null,
        'timezone' => 'UTC',
        'require_publish_approval' => false,
        'credit_debt' => 0,
        'credit_overage_enabled' => false,
        'credit_overage_limit' => null,
        'credit_usage_notification_thresholds' => null,
        'out_of_credits_notification_enabled' => true,
        'suspended_at' => null,
        'suspended_reason' => null,
    ];

    /**
     * Get the user who owns the workspace.
     *
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * Get the times the workspace changed hands, oldest first.
     *
     * @return HasMany<WorkspaceTransfer, $this>
     */
    public function transfers(): HasMany
    {
        return $this->hasMany(WorkspaceTransfer::class)->oldest()->orderBy('id');
    }

    /** Get the id of who owned the workspace at a time, the owner now when it isn't known; null when their account is gone. */
    public function ownerIdAt(?CarbonInterface $time): ?string
    {
        $next = $time instanceof CarbonInterface ? $this->transfers->first(fn (WorkspaceTransfer $transfer): bool => $transfer->created_at?->gt($time) === true) : null;

        return $next instanceof WorkspaceTransfer ? $next->previous_owner_id : $this->owner_id;
    }

    /**
     * Get the workspace's memberships.
     *
     * @return HasMany<WorkspaceMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(WorkspaceMember::class);
    }

    /**
     * Get the workspace's invitations.
     *
     * @return HasMany<WorkspaceInvitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(WorkspaceInvitation::class);
    }

    /**
     * Get the workspace's public API keys.
     *
     * @return HasMany<ApiKey, $this>
     */
    public function apiKeys(): HasMany
    {
        return $this->hasMany(ApiKey::class);
    }

    /**
     * Get the workspace's notification channels.
     *
     * @return HasMany<NotificationChannel, $this>
     */
    public function notificationChannels(): HasMany
    {
        return $this->hasMany(NotificationChannel::class);
    }

    /**
     * Get the rules sending the workspace's notifications to its channels.
     *
     * @return HasMany<NotificationRoute, $this>
     */
    public function notificationRoutes(): HasMany
    {
        return $this->hasMany(NotificationRoute::class);
    }

    /**
     * Get the workspace's audit trail.
     *
     * @return HasMany<AuditLog, $this>
     */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    /**
     * Get the workspace's members as users.
     *
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'workspace_members')->withPivot('role')->withTimestamps();
    }

    /**
     * Get the workspace's subscriptions.
     *
     * @return HasMany<Subscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * Get the workspace's customer records at the gateways.
     *
     * @return HasMany<BillingCustomer, $this>
     */
    public function billingCustomers(): HasMany
    {
        return $this->hasMany(BillingCustomer::class);
    }

    /** Get the workspace's customer id at a gateway, if it has one. */
    public function billingCustomerId(PaymentGateway $gateway): ?string
    {
        $customerId = $this->billingCustomers()->where('gateway', $gateway)->value('gateway_customer_id');

        return is_string($customerId) ? $customerId : null;
    }

    /** Get the workspace's newest subscription that may still bill again. */
    public function liveSubscription(): ?Subscription
    {
        return $this->subscriptions()->whereIn('status', SubscriptionStatus::liveValues())->latest()->first();
    }

    /** Determine if a subscription will renew: it is live and has no end scheduled. */
    public function hasRenewingSubscription(): bool
    {
        return $this->renewingSubscription() instanceof Subscription;
    }

    /** Get the newest subscription that will renew. */
    public function renewingSubscription(): ?Subscription
    {
        return $this->subscriptions()
            ->whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::Trialing, SubscriptionStatus::PastDue])
            ->whereNull('ends_at')
            ->latest()
            ->first();
    }

    /** Get the subscription that currently entitles the workspace to its plan. */
    public function activeSubscription(): ?Subscription
    {
        return once(fn (): ?Subscription => $this->subscriptions()->entitling()->with('plan')->latest()->first());
    }

    /**
     * Get the workspace's plan grants: lifetime purchases and given plans.
     *
     * @return HasMany<PlanGrant, $this>
     */
    public function planGrants(): HasMany
    {
        return $this->hasMany(PlanGrant::class);
    }

    /**
     * Get the workspace's credit pack purchases.
     *
     * @return HasMany<CreditPack, $this>
     */
    public function creditPacks(): HasMany
    {
        return $this->hasMany(CreditPack::class);
    }

    /** Get the highest plan the workspace holds through a grant. */
    public function activePlanGrant(): ?PlanGrant
    {
        return once(fn (): ?PlanGrant => $this->planGrants()->active()->with('plan')->latest('granted_at')->get()
            ->sortByDesc(fn (PlanGrant $grant): int => $grant->plan->tier ?? 0)
            ->first());
    }

    /** Get the plan that applies now: the higher of the subscribed and granted plans, or the default plan. */
    public function currentPlan(): ?Plan
    {
        $plans = array_filter([$this->activePlanGrant()?->plan, $this->activeSubscription()?->plan]);

        usort($plans, fn (Plan $first, Plan $second): int => ($second->tier ?? 0) <=> ($first->tier ?? 0));

        return $plans[0] ?? Plan::default();
    }

    /**
     * Get the allowance percentages owners and admins are emailed at.
     *
     * @return list<int>
     */
    public function creditUsageNotificationThresholds(): array
    {
        $thresholds = $this->credit_usage_notification_thresholds ?? config()->array('billing.credit_notifications.default_thresholds');

        return array_values(array_filter(array_map(fn (mixed $value): int => is_numeric($value) ? (int) $value : 0, $thresholds), fn (int $value): bool => $value > 0 && $value <= 100));
    }

    /**
     * Get the owner and admins, who hear about members and billing, leaving out whoever acted.
     *
     * @return Collection<int, User>
     */
    public function ownersAndAdmins(?User $except = null): Collection
    {
        $contacts = $this->users()->wherePivotIn('role', [Role::Owner->value, Role::Admin->value]);

        if ($except instanceof User) {
            $contacts->whereKeyNot($except->id);
        }

        return $contacts->get();
    }

    /** Get the user's role here, or null when they are not a member. */
    public function roleOf(User $user): ?Role
    {
        if ($this->owner_id === $user->id) {
            return Role::Owner;
        }

        return once(fn (): ?Role => Role::tryFrom($this->cachedRoleValue($user)));
    }

    /** Determine whether the user is a member here, the owner included. */
    public function isMember(User $user): bool
    {
        return $this->roleOf($user) instanceof Role;
    }

    /** Determine whether the user's role here allows the permission. */
    public function allows(User $user, Permission $permission): bool
    {
        return $this->roleOf($user)?->has($permission) ?? false;
    }

    /** Forget the cached role of a member, after it changes. */
    public static function forgetRoleOf(string $workspaceId, string $userId): void
    {
        Cache::forget(self::roleCacheKey($workspaceId, $userId));
    }

    /** Get the member's stored role value, or an empty string when they are not a member. */
    private function cachedRoleValue(User $user): string
    {
        $key = self::roleCacheKey($this->id, $user->id);
        $value = Cache::get($key);

        if (is_string($value)) {
            return $value;
        }

        $value = $this->members()->where('user_id', $user->id)->first()?->role->value ?? '';
        Cache::put($key, $value, self::ROLE_CACHE_SECONDS);

        return $value;
    }

    /** Get the cache key of a member's role. */
    private static function roleCacheKey(string $workspaceId, string $userId): string
    {
        return "workspaces:{$workspaceId}:roles:{$userId}";
    }

    /** Determine whether workflow changes need a review before they go live: switched on, and the plan includes it. */
    public function requiresPublishApproval(): bool
    {
        return $this->require_publish_approval && ($this->currentPlan()?->hasFeature(Feature::WorkflowApprovals) ?? false);
    }

    /** Determine whether a super admin has suspended the workspace. */
    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'require_publish_approval' => 'boolean',
            'suspended_at' => 'datetime',
            'credit_debt' => 'integer',
            'credit_overage_enabled' => 'boolean',
            'credit_overage_limit' => 'integer',
            'credit_usage_notification_thresholds' => 'array',
            'out_of_credits_notification_enabled' => 'boolean',
        ];
    }
}
