<?php

declare(strict_types=1);

namespace App\Services\Admin\Alerts\Evaluators;

use App\Contracts\Admin\AlertEvaluator;
use App\Data\Admin\AlertSignal;
use App\Models\Admin\AlertRule;
use App\Services\Admin\Audit\AuditChainVerifier;

/** Notice the audit log failing its integrity check. */
final readonly class AuditChainBroken implements AlertEvaluator
{
    public function __construct(private AuditChainVerifier $verifier) {}

    /** Get the rule type it answers. */
    public static function type(): string
    {
        return 'audit_chain_broken';
    }

    /**
     * Get the thresholds it uses when a rule doesn't set them.
     *
     * @return array<string, int|float>
     */
    public static function defaults(): array
    {
        return [];
    }

    /**
     * Look now.
     *
     * @return list<AlertSignal>
     */
    public function evaluate(AlertRule $rule): array
    {
        $result = $this->verifier->verify();

        return $result['break'] === null ? [] : [new AlertSignal('audit_chain', 'The super admin audit log failed its integrity check: '.$result['break']['message'], ['reason' => $result['break']['reason'], 'sequence' => $result['break']['sequence']])];
    }
}
