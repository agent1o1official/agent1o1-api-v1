<?php

declare(strict_types=1);

namespace App\Services\Billing\Credits;

use App\Data\Billing\CreditSpend;
use App\Enums\Billing\CreditGrantSource;
use App\Models\Billing\CreditGrant;
use App\Models\Billing\CreditGrantAllocation;
use App\Models\Billing\UsagePeriod;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * Hold a workspace's credits as grants, and spend them in order.
 *
 * Grants that expire soonest are spent first; work no grant could pay for
 * becomes the workspace's debt, which the next grant pays off.
 */
final class CreditWallet
{
    /**
     * Give a workspace credits; a second call with the same idempotency key returns the first grant.
     *
     * @param  array{idempotency_key?: string, usage_period_id?: ?string, starts_at?: CarbonInterface, expires_at?: ?CarbonInterface, remaining?: int, reference?: ?Model, payment_reference?: ?string, granted_by?: ?string, reason?: ?string, settle_debt?: bool}  $options
     */
    public function grant(Workspace $workspace, CreditGrantSource $source, int $amount, array $options = []): CreditGrant
    {
        if ($amount < 0) {
            throw new LogicException('A grant cannot be negative.');
        }

        $key = $options['idempotency_key'] ?? $source->value.':'.Str::uuid();
        $existing = CreditGrant::query()->where('idempotency_key', $key)->first();

        if ($existing !== null) {
            return $existing;
        }

        try {
            return DB::transaction(function () use ($workspace, $source, $amount, $options, $key): CreditGrant {
                $locked = Workspace::query()->whereKey($workspace->id)->lockForUpdate()->firstOrFail();
                $startsAt = $options['starts_at'] ?? now();
                $reference = $options['reference'] ?? null;
                $remaining = min($amount, max(0, $options['remaining'] ?? $amount));
                $settled = ($options['settle_debt'] ?? true) && $startsAt->lte(now()) ? min($locked->credit_debt, $remaining) : 0;

                if ($settled > 0) {
                    $locked->decrement('credit_debt', $settled);
                    $workspace->credit_debt = $locked->credit_debt;
                }

                return CreditGrant::query()->create([
                    'workspace_id' => $locked->id,
                    'usage_period_id' => $options['usage_period_id'] ?? null,
                    'source' => $source,
                    'amount' => $amount,
                    'remaining' => $remaining - $settled,
                    'debt_settled' => $settled,
                    'priority' => $source->defaultPriority(),
                    'starts_at' => $startsAt,
                    'expires_at' => $options['expires_at'] ?? null,
                    'reference_type' => $reference?->getMorphClass(),
                    'reference_id' => $reference?->getKey(),
                    'payment_reference' => $options['payment_reference'] ?? null,
                    'idempotency_key' => $key,
                    'granted_by' => $options['granted_by'] ?? null,
                    'reason' => $settled > 0 ? trim(($options['reason'] ?? '')." (paid {$settled} credits of debt)") : ($options['reason'] ?? null),
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            return CreditGrant::query()->where('idempotency_key', $key)->firstOrFail();
        }
    }

    /** Take up to the given credits from spendable grants; must run in a transaction with the workspace locked. */
    public function spend(Workspace $lockedWorkspace, int $credits): CreditSpend
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Credits must be spent inside a transaction with the workspace locked.');
        }

        $allocations = [];
        $left = $credits;

        $grants = CreditGrant::query()->where('workspace_id', $lockedWorkspace->id)->spendable()->lockForUpdate()->get();

        foreach ($grants as $grant) {
            if ($left === 0) {
                break;
            }

            $take = min($left, $grant->remaining);
            $grant->decrement('remaining', $take);
            $left -= $take;
            $allocations[] = ['grant' => $grant, 'credits' => $take];
        }

        return new CreditSpend($allocations, $left);
    }

    /** Get the credits spendable now, less any debt; can be negative. */
    public function balance(Workspace $workspace): int
    {
        $spendable = (int) CreditGrant::query()->where('workspace_id', $workspace->id)->spendable()->reorder()->sum('remaining');

        return $spendable - $workspace->credit_debt;
    }

    /** Get the size of the pool a period spends from: what is spendable now, plus what its charges already took. */
    public function periodTotal(Workspace $workspace, UsagePeriod $period): int
    {
        $spent = (int) CreditGrantAllocation::query()
            ->whereHas('transaction', fn (Builder $query): Builder => $query->where('workspace_id', $workspace->id)->where('usage_period_id', $period->id))
            ->sum('credits');

        return max(0, $this->balance($workspace)) + $spent;
    }

    /**
     * Take back what is left of a grant, and get how many credits that was.
     *
     * With spentBecomesDebt, what was already spent turns into debt: for refunds, where the money went back but the credits were used.
     */
    public function revoke(CreditGrant $grant, string $reason, bool $spentBecomesDebt = false): int
    {
        return DB::transaction(function () use ($grant, $reason, $spentBecomesDebt): int {
            $workspace = Workspace::query()->whereKey($grant->workspace_id)->lockForUpdate()->firstOrFail();
            $locked = CreditGrant::query()->whereKey($grant->id)->lockForUpdate()->firstOrFail();

            if ($locked->revoked_at !== null) {
                return 0;
            }

            $unspent = $locked->expired_at === null ? $locked->remaining : 0;

            $locked->update(['remaining' => 0, 'revoked_at' => now(), 'revoke_reason' => Str::limit($reason, 250)]);

            if ($spentBecomesDebt) {
                $workspace->increment('credit_debt', (int) $locked->allocations()->sum('credits') + $locked->debt_settled);
            }

            $grant->setRawAttributes($locked->getAttributes(), true);

            return $unspent;
        });
    }

    /** Mark every grant past its expiry as expired, and get how many credits lapsed. */
    public function expireDue(): int
    {
        $lapsed = 0;

        CreditGrant::query()
            ->whereNull('expired_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '<=', now())
            ->eachById(function (CreditGrant $grant) use (&$lapsed): void {
                $lapsed += $grant->remaining;

                $grant->update(['remaining' => 0, 'expired_at' => now(), 'lapsed' => $grant->remaining]);
            });

        return $lapsed;
    }
}
