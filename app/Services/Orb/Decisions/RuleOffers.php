<?php

declare(strict_types=1);

namespace App\Services\Orb\Decisions;

use App\Ai\Tools\Orb\AddRuleTool;
use App\Enums\Approvals\ApprovalSource;
use App\Enums\Approvals\ApprovalStatus;
use App\Models\Approvals\Approval;
use App\Models\Orb\Rule;
use App\Models\Runtime\ToolCall;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Orb\Safety\InformationTiers;

/**
 * Notice when a member keeps allowing the same action to the same place and people, so its next card can offer to always allow it.
 *
 * Nothing is offered that a rule couldn't let run: payments and the like,
 * health, money or private details, anything the safety check flagged, and
 * anything the member already has a rule about. An action that names neither
 * a place nor people isn't offered either, as its rule would cover everywhere.
 */
final readonly class RuleOffers
{
    private const int LOOK_BACK = 50;

    /**
     * Create a new service instance.
     */
    public function __construct(
        private ActionClassifier $classifier,
        private InformationTiers $tiers,
    ) {}

    /**
     * Get the offer for a card, or null when there is none to make.
     *
     * @return ?array{times: int, question: string}
     */
    public function for(Approval $approval, ToolCall $call, string $userId): ?array
    {
        $after = config()->integer('orb.offer_rule_after');

        if ($after <= 0 || ! $this->couldRunByRule($approval, $call, $userId)) {
            return null;
        }

        $times = $this->timesAllowedInARow($approval, $userId);

        return $times < $after ? null : ['times' => $times, 'question' => "You allowed this the last {$times} times. Always allow it?"];
    }

    /** Determine whether a rule could let the action run, and the member has none about it yet. */
    private function couldRunByRule(Approval $approval, ToolCall $call, string $userId): bool
    {
        $tool = $this->tool($approval);
        $recipients = $approval->recipients ?? [];

        if ($tool === '' || $tool === AddRuleTool::NAME || (blank($approval->destination) && $recipients === [])) {
            return false;
        }

        if (($approval->safety_verdict['level'] ?? 'clear') !== 'clear' || $this->classifier->categories($tool, $call->effect) !== []) {
            return false;
        }

        $words = (json_encode($approval->payload['arguments'] ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '').' '.$approval->content_preview;

        if ($this->tiers->classify($words)['consent'] !== []) {
            return false;
        }

        return Rule::query()->where('workspace_id', $approval->workspace_id)->where('user_id', $userId)->where('tool', $tool)->where('enabled', true)->get()
            ->doesntContain(fn (Rule $rule): bool => $rule->covers($approval->destination, $recipients));
    }

    /** Count the member's latest decisions on the same action, place and people, back to the last one they declined or changed. */
    private function timesAllowedInARow(Approval $approval, string $userId): int
    {
        return Approval::query()
            ->where('workspace_id', $approval->workspace_id)
            ->where('source', ApprovalSource::OrbAction)
            ->where('decided_by', $userId)
            ->whereIn('status', [ApprovalStatus::Approved, ApprovalStatus::Rejected])
            ->where('payload->tool', $this->tool($approval))
            ->where('destination', $approval->destination)
            ->latest('decided_at')
            ->latest('id')
            ->limit(self::LOOK_BACK)
            ->get()
            ->filter(fn (Approval $past): bool => $this->people($past) === $this->people($approval))
            ->takeWhile(fn (Approval $past): bool => $past->status === ApprovalStatus::Approved && $past->edited_arguments === null)
            ->count();
    }

    /** Get the name of the action. */
    private function tool(Approval $approval): string
    {
        return Cast::string($approval->payload['tool'] ?? '');
    }

    /**
     * Get who the action reaches, in one order and case.
     *
     * @return list<string>
     */
    private function people(Approval $approval): array
    {
        $people = array_map(fn (string $recipient): string => mb_strtolower(trim($recipient)), $approval->recipients ?? []);
        sort($people);

        return $people;
    }
}
