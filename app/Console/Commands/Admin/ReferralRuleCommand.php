<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Console\Commands\Admin\Concerns\ManagesReferrals;
use App\Models\Billing\ReferralProgram;
use App\Models\Billing\ReferralRule;
use App\Services\Admin\Growth\ReferralAdmin;
use App\Services\Admin\Growth\ReferralFields;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Add and change what a referral programme rewards, as the admin panel does. */
#[Signature('referrals:rule
    {action : add, update, toggle, move or delete}
    {target : The programme\'s name or id for add, else the rule\'s id}
    {--set=* : A field as key=value, such as credits=500; repeat for several}
    {--position= : The place to move it to, starting at 0}
    {--force : Delete without asking}')]
#[Description('Add, change, switch, move or delete a referral rule (audited)')]
final class ReferralRuleCommand extends Command
{
    use ManagesReferrals;

    private const array LIST_FIELDS = ['conditions.plan_slugs', 'conditions.payment_sources', 'conditions.billing_intervals'];

    /** Execute the console command. */
    public function handle(ReferralAdmin $admin): int
    {
        return $this->attempt(function () use ($admin): bool {
            $action = $this->named('action');

            if (! in_array($action, ['add', 'update', 'toggle', 'move', 'delete'], true)) {
                return $this->refuse('Unknown action. Use add, update, toggle, move or delete.');
            }

            if ($action === 'add') {
                $program = $this->findProgram($this->named('target'));

                return $program instanceof ReferralProgram && $this->add($admin, $program);
            }

            $rule = $this->findById(ReferralRule::query(), $this->named('target'), 'rule');

            return $rule instanceof ReferralRule && match ($action) {
                'update' => $this->update($admin, $rule),
                'toggle' => $this->toggle($admin, $rule),
                'move' => $this->move($admin, $rule),
                default => $this->delete($admin, $rule),
            };
        });
    }

    /** Add a rule. */
    private function add(ReferralAdmin $admin, ReferralProgram $program): bool
    {
        $rule = $admin->createRule(null, $program, $this->fields(isNew: true));
        $this->components->info("Added \"{$rule->name}\" ({$this->shortId($rule->id)}): {$this->gives($rule)} for the {$rule->recipient->value}.");

        return true;
    }

    /** Change a rule. */
    private function update(ReferralAdmin $admin, ReferralRule $rule): bool
    {
        $admin->updateRule(null, $rule, $this->fields(isNew: false));
        $this->components->info("Updated \"{$rule->name}\": {$this->gives($rule->refresh())}.");

        return true;
    }

    /** Switch a rule on or off. */
    private function toggle(ReferralAdmin $admin, ReferralRule $rule): bool
    {
        $this->components->info("\"{$rule->name}\" is now ".($admin->toggleRule(null, $rule) ? 'on' : 'off').'.');

        return true;
    }

    /** Move a rule to another place in the order. */
    private function move(ReferralAdmin $admin, ReferralRule $rule): bool
    {
        $position = $this->text('position');

        if ($position === null || ! ctype_digit($position)) {
            return $this->refuse('Pass --position with a number, starting at 0.');
        }

        $ids = $rule->program->rules()->whereKeyNot($rule->id)->orderBy('sort_order')->get(['id'])->map(fn (ReferralRule $other): string => $other->id)->all();
        array_splice($ids, (int) $position, 0, [$rule->id]);
        $admin->reorderRules(null, $rule->program, $ids);
        $this->components->info("Moved \"{$rule->name}\".");

        return true;
    }

    /** Delete a rule once it is confirmed. */
    private function delete(ReferralAdmin $admin, ReferralRule $rule): bool
    {
        if ($this->option('force') !== true && ! $this->components->confirm("Delete \"{$rule->name}\"? Rewards it already gave are kept.")) {
            return true;
        }

        $admin->deleteRule(null, $rule);
        $this->components->info("Deleted \"{$rule->name}\".");

        return true;
    }

    /**
     * Get the fields given, checked.
     *
     * @return array<string, mixed>
     */
    private function fields(bool $isNew): array
    {
        $fields = $this->settings($this->option('set'), self::LIST_FIELDS);

        return $this->validated($fields, ReferralFields::rule($isNew, $fields['trigger'] ?? null, $fields['reward'] ?? null, isset($fields['amount_percent'])));
    }
}
