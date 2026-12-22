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

/** List, show and change referral programmes, as the admin panel does. */
#[Signature('referrals:program
    {action : list, show, create, update, default, copy or delete}
    {program? : The programme\'s name or id}
    {--set=* : A setting as key=value, such as hold_days=7; repeat for several}
    {--reason= : Why, for the audit log}
    {--force : Delete without asking}')]
#[Description('List, show, create, change, copy or delete a referral programme (audited)')]
final class ReferralProgramCommand extends Command
{
    use ManagesReferrals;

    /** Execute the console command. */
    public function handle(ReferralAdmin $admin): int
    {
        return $this->attempt(function () use ($admin): bool {
            $action = $this->named('action');

            if ($action === 'list') {
                return $this->list();
            }

            if ($action === 'create') {
                $program = $admin->createProgram(null, $this->validated($this->settings($this->option('set'), ['referrer_plan_ids']), ReferralFields::program(isNew: true)));
                $this->components->info("Created \"{$program->name}\" ({$this->shortId($program->id)}). Add rules with `referrals:rule add {$this->shortId($program->id)}`.");

                return true;
            }

            if (! in_array($action, ['show', 'update', 'default', 'copy', 'delete'], true)) {
                return $this->refuse('Unknown action. Use list, show, create, update, default, copy or delete.');
            }

            $program = $this->findProgram($this->named('program'));

            return $program instanceof ReferralProgram && $this->change($admin, $program, $action);
        });
    }

    /** Carry out an action on one programme. */
    private function change(ReferralAdmin $admin, ReferralProgram $program, string $action): bool
    {
        if ($action === 'show') {
            return $this->show($program);
        }

        if ($action === 'delete' && $this->option('force') !== true && ! $this->components->confirm("Delete \"{$program->name}\"?")) {
            return true;
        }

        if ($action === 'update') {
            $admin->updateProgram(null, $program, $this->validated($this->settings($this->option('set'), ['referrer_plan_ids']), ReferralFields::program(isNew: false)));
        } elseif ($action === 'default') {
            $admin->makeDefault(null, $program, $this->reason());
        } elseif ($action === 'delete') {
            $admin->deleteProgram(null, $program, $this->reason());
        }

        $this->components->info(match ($action) {
            'copy' => "Created \"{$admin->copyProgram(null, $program)->name}\", switched off.",
            'default' => "\"{$program->name}\" is now the default programme.",
            'delete' => "Deleted \"{$program->name}\".",
            default => "Updated \"{$program->name}\".",
        });

        return true;
    }

    /** List the programmes. */
    private function list(): bool
    {
        $this->table(['Id', 'Name', 'Running', 'Default', 'Hold days', 'Rules'], ReferralProgram::query()->withCount('rules')->latest()->get()->map(fn (ReferralProgram $program): array => [
            $this->shortId($program->id), $program->name, $program->isLive() ? 'yes' : 'no', $program->is_default ? 'yes' : 'no', $program->hold_days, $program->getAttribute('rules_count'),
        ])->all());

        return true;
    }

    /** Show a programme's settings and rules. */
    private function show(ReferralProgram $program): bool
    {
        $this->line("<info>{$program->name}</info> ({$program->id}): ".($program->isLive() ? 'running' : 'not running').($program->is_default ? ', default' : ''));
        $settings = array_diff_key($program->attributesToArray(), array_flip(['id', 'name', 'is_default', 'created_at', 'updated_at']));
        $this->table(['Setting', 'Value'], array_map(fn (string $key, mixed $value): array => [$key, $value === null ? '-' : (is_string($value) ? $value : json_encode($value))], array_keys($settings), $settings));
        $this->table(['Id', 'Rule', 'When', 'For', 'Gives', 'On'], $program->rules()->with('plan')->orderBy('sort_order')->get()->map(fn (ReferralRule $rule): array => [
            $this->shortId($rule->id), $rule->name, $rule->trigger->value, $rule->recipient->value, $this->gives($rule), $rule->getAttribute('is_active') === true ? 'yes' : 'no',
        ])->all());

        return true;
    }
}
