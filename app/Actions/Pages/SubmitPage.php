<?php

declare(strict_types=1);

namespace App\Actions\Pages;

use App\Actions\Workflows\StartWorkflowRun;
use App\Exceptions\Billing\InsufficientCredits;
use App\Exceptions\Pages\PageLimitReached;
use App\Exceptions\Workflows\WorkflowNotPublished;
use App\Models\Auth\User;
use App\Models\Pages\Page;
use App\Models\Pages\PageSubmission;
use App\Models\Workflows\Workflow;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Workflows\WorkflowInterface;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Start a Playbook run from a page, checked against the Playbook's inputs so a page can't start a run the Playbook would refuse.
 *
 * A visitor's run goes as whoever published the page, as a trigger runs as
 * its creator; once they have left the workspace, it goes as its owner.
 */
final readonly class SubmitPage
{
    /** Create a new action instance. */
    public function __construct(private WorkflowInterface $interface, private StartWorkflowRun $start) {}

    /**
     * Start a run, getting the submission and the secret that reads its result.
     *
     * @param  array<string, mixed>  $input
     *
     * @return array{0: PageSubmission, 1: string}
     *
     * @throws ValidationException
     * @throws PageLimitReached
     * @throws WorkflowNotPublished
     * @throws InsufficientCredits
     */
    public function handle(Page $page, array $input, ?User $user, ?string $visitorHash = null, bool $test = false, string $variant = 'a'): array
    {
        $workflow = $page->workflow;
        abort_if(! $workflow instanceof Workflow || $workflow->trashed(), 404, 'This page is not available.');

        if (! $test) {
            $this->assertUnderDailyLimit($page);
        }

        $input = $this->validated($workflow, $input);
        $run = $this->start->handle($workflow, $input, $user ?? $page->actingUser(), 'page');
        $secret = Str::random(40);

        $submission = $page->submissions()->create([
            'workspace_id' => $page->workspace_id,
            'run_id' => $run->id,
            'user_id' => $user?->id,
            'visitor_hash' => $visitorHash,
            'secret_hash' => hash('sha256', $secret),
            'is_test' => $test,
            'variant' => $variant === 'b' ? 'b' : 'a',
            'input' => $input,
        ]);

        return [$submission->setRelation('run', $run), $secret];
    }

    /**
     * Check the input against the Playbook's inputs, naming fields by their labels, and fill in defaults.
     *
     * @param  array<string, mixed>  $input
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function validated(Workflow $workflow, array $input): array
    {
        $labels = [];

        foreach ($this->interface->describe($workflow)['fields'] as $field) {
            $labels["input.{$field['key']}"] = $field['label'] !== '' ? $field['label'] : $field['key'];
        }

        $validated = Validator::make(['input' => $input], ['input' => ['nullable', 'array'], ...$this->interface->rules($workflow)], [], $labels)->validate();

        return $this->interface->applyDefaults($workflow, Cast::array($validated['input'] ?? []));
    }

    /**
     * Refuse a run past the page's daily limit.
     *
     * @throws PageLimitReached
     */
    private function assertUnderDailyLimit(Page $page): void
    {
        if ($page->max_runs_per_day === null) {
            return;
        }

        $used = $page->submissions()->where('is_test', false)->where('created_at', '>=', now()->subDay())->count();

        if ($used >= $page->max_runs_per_day) {
            throw new PageLimitReached('This page has reached its limit for today. Try again tomorrow.');
        }
    }
}
