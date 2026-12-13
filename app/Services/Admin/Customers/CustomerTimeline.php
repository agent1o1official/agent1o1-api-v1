<?php

declare(strict_types=1);

namespace App\Services\Admin\Customers;

use App\Enums\Admin\SuperAdminAbility;
use App\Models\Admin\SuperAdmin;
use App\Models\Admin\SuperAdminAuditLog;
use App\Models\Auth\User;
use App\Models\Billing\CreditTransaction;
use App\Models\Billing\PlanGrant;
use App\Models\Runs\Run;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * One feed of what happened to a user or workspace, newest first: runs, credit charges, plan grants and super admin changes.
 *
 * A page is the newest events older than `before`; `next` is the time to pass
 * as `before` for the page after it. Kinds the admin may not see are named
 * in `skipped`.
 */
final readonly class CustomerTimeline
{
    public const array TYPES = ['run', 'credits', 'plan', 'admin'];

    public const int MAX_LIMIT = 100;

    /**
     * Get a page.
     *
     * @param  list<string>  $types
     *
     * @return array{events: list<array<string, mixed>>, next: ?string, skipped: list<string>}
     */
    public function page(SuperAdmin $admin, User|Workspace $subject, ?CarbonInterface $before = null, array $types = [], int $limit = 25): array
    {
        $limit = max(1, min($limit, self::MAX_LIMIT));
        $types = $types === [] ? self::TYPES : array_values(array_intersect(self::TYPES, $types));
        $events = [];
        $skipped = [];

        foreach ($types as $type) {
            if ($subject instanceof User && in_array($type, ['credits', 'plan'], true)) {
                continue;
            }

            $ability = match ($type) {
                'run' => SuperAdminAbility::RunsView,
                'admin' => SuperAdminAbility::AuditView,
                default => SuperAdminAbility::BillingView,
            };

            if (! $admin->hasAbility($ability)) {
                $skipped[] = $type;

                continue;
            }

            array_push($events, ...match ($type) {
                'run' => $this->runs($subject, $before, $limit),
                'credits' => $this->credits($subject->id, $before, $limit),
                'plan' => $this->planGrants($subject->id, $before, $limit),
                default => $this->adminActions($subject, $before, $limit),
            });
        }

        usort($events, fn (array $a, array $b): int => $b['at']->getTimestamp() <=> $a['at']->getTimestamp());
        $page = array_slice($events, 0, $limit);
        $last = $page === [] ? null : array_last($page);

        return ['events' => $page, 'next' => count($events) > $limit && $last !== null ? $last['at']->toIso8601String() : null, 'skipped' => $skipped];
    }

    /**
     * Get runs.
     *
     * @return list<array{at: CarbonInterface}&array<string, mixed>>
     */
    private function runs(User|Workspace $subject, ?CarbonInterface $before, int $limit): array
    {
        $runs = Run::query()->with('workspace')
            ->when($subject instanceof Workspace, fn (Builder $query): Builder => $query->where('workspace_id', $subject->id), fn (Builder $query): Builder => $query->where('triggered_by', $subject->id))
            ->when($before instanceof CarbonInterface, fn (Builder $query): Builder => $query->where('created_at', '<', $before))->latest()->limit($limit + 1)->get();

        return array_values($runs->map(fn (Run $run): array => ['type' => 'run', 'id' => $run->id, 'at' => $run->created_at ?? now(), 'status' => $run->status->value, 'workspace' => ['id' => $run->workspace->id, 'name' => $run->workspace->name], 'trigger_type' => $run->getAttribute('trigger_type'), 'error' => $run->error === null ? null : Str::limit($run->error, 200)])->all());
    }

    /**
     * Get credit charges.
     *
     * @return list<array{at: CarbonInterface}&array<string, mixed>>
     */
    private function credits(string $workspaceId, ?CarbonInterface $before, int $limit): array
    {
        $transactions = CreditTransaction::query()->where('workspace_id', $workspaceId)
            ->when($before instanceof CarbonInterface, fn (Builder $query): Builder => $query->where('created_at', '<', $before))->latest()->limit($limit + 1)->get();

        return array_values($transactions->map(fn (CreditTransaction $transaction): array => ['type' => 'credits', 'id' => $transaction->id, 'at' => $transaction->created_at ?? now(), 'credits' => $transaction->getAttribute('credits'), 'source_type' => $transaction->getAttribute('source_type'), 'reason' => $transaction->getAttribute('reason')])->all());
    }

    /**
     * Get plan grants.
     *
     * @return list<array{at: CarbonInterface}&array<string, mixed>>
     */
    private function planGrants(string $workspaceId, ?CarbonInterface $before, int $limit): array
    {
        $grants = PlanGrant::query()->with('plan')->where('workspace_id', $workspaceId)
            ->when($before instanceof CarbonInterface, fn (Builder $query): Builder => $query->where('created_at', '<', $before))->latest()->limit($limit + 1)->get();

        return array_values($grants->map(fn (PlanGrant $grant): array => ['type' => 'plan', 'id' => $grant->id, 'at' => $grant->granted_at ?? $grant->created_at ?? now(), 'plan' => $grant->plan?->name, 'status' => $grant->status->value, 'source' => $grant->source->value, 'expires_at' => $grant->expires_at])->all());
    }

    /**
     * Get super admin changes; looking alone isn't one.
     *
     * @return list<array{at: CarbonInterface}&array<string, mixed>>
     */
    private function adminActions(User|Workspace $subject, ?CarbonInterface $before, int $limit): array
    {
        $entries = SuperAdminAuditLog::query()->with('admin')->where('subject_type', CustomerSubjects::label($subject))->where('subject_id', $subject->id)
            ->whereNotLike('action', '%viewed')
            ->when($before instanceof CarbonInterface, fn (Builder $query): Builder => $query->where('created_at', '<', $before))
            ->orderByDesc('sequence')->limit($limit + 1)->get();

        return array_values($entries->map(fn (SuperAdminAuditLog $entry): array => ['type' => 'admin', 'id' => $entry->id, 'at' => $entry->created_at ?? now(), 'action' => $entry->getAttribute('action'), 'reason' => $entry->getAttribute('reason'), 'actor' => $entry->admin->name ?? $entry->actor_label])->all());
    }
}
