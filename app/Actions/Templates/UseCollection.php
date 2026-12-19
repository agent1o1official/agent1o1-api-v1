<?php

declare(strict_types=1);

namespace App\Actions\Templates;

use App\Enums\Billing\PlanLimit;
use App\Enums\Templates\TemplateType;
use App\Exceptions\Billing\PlanLimitExceeded;
use App\Exceptions\Templates\TemplateNotUsable;
use App\Models\Auth\User;
use App\Models\Templates\TemplateCollection;
use App\Models\Templates\TemplateCollectionItem;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\PlanLimits;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Facades\DB;

/**
 * Make everything in a collection: its Playbooks and agents, then its pages, each wired to the first Playbook the collection made; a page with no Playbook to run is skipped.
 *
 * The plan's caps are checked for the whole collection first, and it is made
 * in one transaction, so it never stops halfway.
 */
final readonly class UseCollection
{
    public function __construct(private UseTemplate $use, private PlanLimits $limits) {}

    /**
     * Use it, getting what was made and what was skipped.
     *
     * @return array{made: list<array{type: string, id: string, name: string}>, skipped: list<array{template_id: string, reason: string}>}
     *
     * @throws TemplateNotUsable
     * @throws PlanLimitExceeded
     */
    public function handle(TemplateCollection $collection, Workspace $workspace, User $user): array
    {
        if (! $collection->isVisibleTo($workspace)) {
            throw new TemplateNotUsable('That collection isn\'t available here.');
        }

        $items = $collection->items()->with('template')->get()->filter(fn (TemplateCollectionItem $item): bool => $item->template->isVisibleTo($workspace));
        [$pages, $others] = $items->partition(fn (TemplateCollectionItem $item): bool => $item->template->type === TemplateType::Page);
        $workflows = $others->filter(fn (TemplateCollectionItem $item): bool => $item->template->type === TemplateType::Workflow)->count();
        $agents = $others->count() - $workflows;

        foreach ([[PlanLimit::Workflows, $workflows], [PlanLimit::Agents, $agents], [PlanLimit::Pages, $workflows > 0 ? $pages->count() : 0]] as [$limit, $count]) {
            if ($count > 0) {
                $this->limits->assertCanCreate($workspace, $limit, $count);
            }
        }

        return DB::transaction(fn (): array => $this->make([...$others->all(), ...$pages->all()], $workspace, $user));
    }

    /**
     * Make each item in order.
     *
     * @param  list<TemplateCollectionItem>  $items
     *
     * @return array{made: list<array{type: string, id: string, name: string}>, skipped: list<array{template_id: string, reason: string}>}
     */
    private function make(array $items, Workspace $workspace, User $user): array
    {
        $made = [];
        $skipped = [];
        $firstWorkflow = null;

        foreach ($items as $item) {
            $template = $item->template;

            if ($template->type === TemplateType::Page && ! $firstWorkflow instanceof Workflow) {
                $skipped[] = ['template_id' => $template->id, 'reason' => 'This page needs a Playbook to run; make it from the template once you have one.'];

                continue;
            }

            $thing = $this->use->handle($template, $workspace, $user, ['workflow_id' => $firstWorkflow?->id]);
            $firstWorkflow ??= $thing instanceof Workflow ? $thing : null;
            $made[] = ['type' => $template->type->value, 'id' => Cast::string($thing->getKey()), 'name' => $thing->name];
        }

        return ['made' => $made, 'skipped' => $skipped];
    }
}
