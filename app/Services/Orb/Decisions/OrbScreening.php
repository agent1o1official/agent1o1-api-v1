<?php

declare(strict_types=1);

namespace App\Services\Orb\Decisions;

use App\Data\Runtime\ActionPreview;
use App\Data\Runtime\ActionVerdict;
use App\Enums\Integrations\ActionEffect;
use App\Enums\Orb\ActionCategory;
use App\Enums\Runtime\Screening;
use App\Models\Orb\Rule;
use App\Models\Runtime\Session;

/**
 * Orb's own screening of an action that changes something: never-allowed actions are refused, payments, purchases, deletions and new accounts always ask, and the member's rules let the rest run without asking.
 */
final readonly class OrbScreening
{
    public function __construct(private ActionClassifier $classifier) {}

    /**
     * Screen a call; null leaves it to Orb's approval threshold.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function screen(Session $session, string $tool, array $arguments, ActionEffect $effect, ActionPreview $preview): ?ActionVerdict
    {
        if ($effect === ActionEffect::Read) {
            return null;
        }

        $categories = $this->classifier->categories($tool, $effect);
        $never = array_values(array_filter($categories, fn (ActionCategory $category): bool => $category->isNeverAllowed()));

        if ($never !== []) {
            return new ActionVerdict(Screening::Refuse, 'Orb never does '.$never[0]->label());
        }

        if ($categories !== []) {
            return new ActionVerdict(Screening::Ask, ucfirst($categories[0]->label()).' always need your decision.');
        }

        $rule = Rule::query()
            ->where('workspace_id', $session->workspace_id)
            ->where('user_id', $session->user_id)
            ->where('tool', $tool)
            ->where('enabled', true)
            ->get()
            ->first(fn (Rule $rule): bool => $rule->covers($preview->destination, $preview->recipients));

        if (! $rule instanceof Rule) {
            return null;
        }

        $rule->forceFill(['last_used_at' => now()])->save();

        return new ActionVerdict(Screening::Allow, "Your rule: {$rule->description}");
    }
}
