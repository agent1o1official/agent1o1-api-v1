<?php

declare(strict_types=1);

namespace App\Services\Orb\Decisions;

use App\Data\Runtime\ActionPreview;
use App\Data\Runtime\ActionVerdict;
use App\Enums\Integrations\ActionEffect;
use App\Enums\Orb\ActionCategory;
use App\Enums\Orb\RuleEffect;
use App\Enums\Runtime\Screening;
use App\Models\Orb\Rule;
use App\Models\Runtime\Session;
use App\Services\Orb\Safety\InformationTiers;
use App\Services\Orb\Safety\SafetyCheck;
use Illuminate\Database\Eloquent\Collection;

/**
 * Orb's own screening of an action that changes something: never-allowed actions and anything carrying a login, card, bank or ID number are refused; payments, purchases, deletions, new accounts and health, money or private details always ask; and every action that reaches outside gets a separate safety check against what the member asked, which must come back clear for a rule to let it run unasked.
 */
final readonly class OrbScreening
{
    public function __construct(
        private ActionClassifier $classifier,
        private InformationTiers $tiers,
        private SafetyCheck $safety,
    ) {}

    /**
     * Screen a call; null leaves it to Orb's approval threshold.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function screen(Session $session, string $tool, array $arguments, ActionEffect $effect, ActionPreview $preview): ?ActionVerdict
    {
        $verdict = $this->verdict($session, $tool, $arguments, $effect, $preview);
        $minutes = config()->integer('orb.decision_expires_minutes');

        if ($verdict?->screening !== Screening::Ask || $minutes <= 0) {
            return $verdict;
        }

        return new ActionVerdict($verdict->screening, $verdict->reason, $verdict->safety, now()->addMinutes($minutes));
    }

    /**
     * Decide on a call before the time limit on asking is added.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function verdict(Session $session, string $tool, array $arguments, ActionEffect $effect, ActionPreview $preview): ?ActionVerdict
    {
        if ($effect === ActionEffect::Read) {
            return null;
        }

        $categories = $this->classifier->categories($tool, $effect);
        $never = array_values(array_filter($categories, fn (ActionCategory $category): bool => $category->isNeverAllowed()));

        if ($never !== []) {
            return new ActionVerdict(Screening::Refuse, 'Orb never does '.$never[0]->label());
        }

        $own = $this->ownRules($session, $tool, $preview);
        $denied = $own->first(fn (Rule $rule): bool => $rule->effect === RuleEffect::Deny);

        if ($denied instanceof Rule) {
            return new ActionVerdict(Screening::Refuse, "your rule says never: {$denied->description}");
        }

        $tiers = $this->tiers->classify((json_encode($arguments, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '').' '.($preview->contentPreview ?? ''));

        if ($tiers['never'] !== []) {
            return new ActionVerdict(Screening::Refuse, 'Orb never shares '.$tiers['never'][0]);
        }

        $asks = $own->first(fn (Rule $rule): bool => $rule->effect === RuleEffect::Ask);

        if ($effect->rank() < ActionEffect::External->rank()) {
            return match (true) {
                $categories !== [] => new ActionVerdict(Screening::Ask, ucfirst($categories[0]->label()).' always need your decision.'),
                $asks instanceof Rule => new ActionVerdict(Screening::Ask, "Your rule: {$asks->description}"),
                default => null,
            };
        }

        $safety = config()->boolean('orb.safety_check') ? $this->safety->review($session, $tool, $arguments, $preview) : null;

        if ($categories !== []) {
            return new ActionVerdict(Screening::Ask, ucfirst($categories[0]->label()).' always need your decision.', $safety);
        }

        if ($tiers['consent'] !== []) {
            return new ActionVerdict(Screening::Ask, 'This shares '.implode(' and ', $tiers['consent']).', which always needs your decision.', $safety);
        }

        if ($asks instanceof Rule) {
            return new ActionVerdict(Screening::Ask, "Your rule: {$asks->description}", $safety);
        }

        $rule = $own->first(fn (Rule $rule): bool => $rule->effect === RuleEffect::Allow);

        if (! $rule instanceof Rule || ($safety !== null && $safety['level'] !== 'clear')) {
            return new ActionVerdict(Screening::Ask, $safety === null || $safety['level'] === 'clear' ? null : 'The safety check wants you to look at this: '.implode(' ', $safety['reasons']), $safety);
        }

        $rule->forceFill(['last_used_at' => now()])->save();

        return new ActionVerdict(Screening::Allow, "Your rule: {$rule->description}", $safety);
    }

    /**
     * Get the member's switched-on rules for this action that cover where it goes and to whom.
     *
     * @return Collection<int, Rule>
     */
    private function ownRules(Session $session, string $tool, ActionPreview $preview): Collection
    {
        return Rule::query()
            ->where('workspace_id', $session->workspace_id)
            ->where('user_id', $session->user_id)
            ->where('tool', $tool)
            ->where('enabled', true)
            ->get()
            ->filter(fn (Rule $rule): bool => $rule->covers($preview->destination, $preview->recipients))
            ->values();
    }
}
