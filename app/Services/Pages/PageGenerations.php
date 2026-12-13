<?php

declare(strict_types=1);

namespace App\Services\Pages;

use App\Ai\Agents\Pages\PageDesignerAgent;
use App\Data\Ai\AiCallRequest;
use App\Events\Pages\PageActivity;
use App\Exceptions\Pages\PageChangeRefused;
use App\Jobs\Pages\GeneratePageJob;
use App\Models\Auth\User;
use App\Models\Pages\Page;
use App\Models\Pages\PageGeneration;
use App\Models\Pages\PageVersion;
use App\Models\Workflows\Workflow;
use App\Services\Ai\Calls\AiCalls;
use App\Services\Ai\Catalog\WorkspaceModels;
use App\Services\Billing\Credits\CreditGate;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Workflows\WorkflowInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Ai\Responses\StructuredAgentResponse;
use Throwable;

/**
 * Asking AI to design or rework a page: the request returns at once, the design runs in the background, and its result waits as a proposal until a member applies it to the draft, the old draft saved as a version first.
 *
 * Runs on the workspace's default model, else the Playbook builder's own, and
 * is charged to the generation.
 */
final readonly class PageGenerations
{
    public const string FAILURE_MESSAGE = 'The AI couldn\'t design this page. Try again, or describe what you want differently.';

    private const int CURRENT_PAGE_LIMIT = 24000;

    public function __construct(
        private CreditGate $credits,
        private AiCalls $calls,
        private WorkspaceModels $models,
        private PageSchema $schema,
        private WorkflowInterface $interface,
        private PageVersions $versions,
    ) {}

    /**
     * Ask for a design.
     *
     * @throws PageChangeRefused
     */
    public function start(Page $page, User $user, string $prompt, string $variant = 'a', bool $keepTheme = true): PageGeneration
    {
        $this->credits->assertCanSpend($page->workspace);

        if ($variant === 'b' && $page->variant_content === null) {
            throw new PageChangeRefused('This page has no version B.', 409);
        }

        $generation = $page->generations()->create(['user_id' => $user->id, 'prompt' => trim($prompt), 'variant' => $variant, 'keep_theme' => $keepTheme]);
        dispatch(new GeneratePageJob($generation->id));

        return $generation->refresh();
    }

    /** Design the page for a generation, keeping the result as its proposal. */
    public function run(PageGeneration $generation): void
    {
        if ($generation->isFinished()) {
            return;
        }

        $page = $generation->page;
        $workflow = $page->workflow;

        if (! $workflow instanceof Workflow || $workflow->trashed()) {
            $this->finish($generation, PageGeneration::FAILED, error: 'The Playbook this page runs is in the trash.');

            return;
        }

        $generation->update(['status' => PageGeneration::RUNNING]);
        $current = $page->contentFor($generation->variant, published: false) ?? $page->content;

        try {
            $outcome = $this->calls->run(
                new AiCallRequest($page->workspace, 'page_generation', userId: $generation->user_id, model: $this->models->default($page->workspace_id)->slug ?? config()->string('workflows.builder.model_catalog'), chargedFor: $generation, reason: 'Page design'),
                fn (array $providers): StructuredAgentResponse => new PageDesignerAgent()->prompt($this->prompt($generation, $workflow, $current), provider: $providers),
            );
            $content = $this->schema->bindToWorkflow(Cast::array($outcome->result->toArray()), $workflow);
        } catch (Throwable $e) {
            report($e);
            $this->finish($generation, PageGeneration::FAILED, error: self::FAILURE_MESSAGE);

            return;
        }

        if ($generation->keep_theme) {
            $content['theme'] = $current['theme'];
        }

        $this->finish($generation, PageGeneration::COMPLETED, $content);
    }

    /**
     * Put a design into the draft it was made for, saving the old draft as a version first.
     *
     * @throws PageChangeRefused
     */
    public function apply(PageGeneration $generation, User $user): Page
    {
        if ($generation->status !== PageGeneration::COMPLETED || $generation->content === null) {
            throw new PageChangeRefused('This design isn\'t ready.', 409);
        }

        if ($generation->applied_at !== null) {
            throw new PageChangeRefused('This design was already applied.', 409);
        }

        $page = $generation->page;

        if ($generation->variant === 'b' && $page->variant_content === null) {
            throw new PageChangeRefused('This page no longer has a version B.', 409);
        }

        return DB::transaction(function () use ($generation, $page, $user): Page {
            $this->versions->snapshot($page, PageVersion::BEFORE_GENERATION, $user, 'Before AI design');
            $content = $this->schema->normalize($generation->content ?? []);

            if ($generation->variant === 'b') {
                $page->variant_content = $content;
            } else {
                $page->content = $content;
            }

            $page->save();
            $generation->update(['applied_at' => now()]);

            return $page;
        });
    }

    /**
     * Describe the request, the Playbook and the current page for the designer.
     *
     * @param  array<string, mixed>  $current
     */
    private function prompt(PageGeneration $generation, Workflow $workflow, array $current): string
    {
        $inputs = array_map(fn (array $field): array => array_filter([
            'key' => $field['key'],
            'label' => $field['label'],
            'type' => $field['type'],
            'required' => $field['required'],
            'choices' => array_column($field['options'], 'value') ?: null,
            'help' => $field['help'],
        ], fn (mixed $value): bool => $value !== null), $this->interface->describe($workflow)['fields']);
        $json = fn (mixed $value): string => (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return implode("\n\n", [
            "Request:\n{$generation->prompt}",
            "Page name: {$generation->page->name}",
            'Playbook: '.$workflow->name.(filled($workflow->description) ? ' - '.Cast::string($workflow->description) : ''),
            "Playbook inputs (one field block each):\n".$json($inputs),
            "Playbook outputs (show with output blocks):\n".$json(array_column($this->interface->outputs($workflow), 'name')),
            "Current page:\n".Str::limit($json($current), self::CURRENT_PAGE_LIMIT, ' …(cut)'),
        ]);
    }

    /**
     * Record how it ended and tell the builder.
     *
     * @param  ?array<string, mixed>  $content
     */
    private function finish(PageGeneration $generation, string $status, ?array $content = null, ?string $error = null): void
    {
        $generation->update(['status' => $status, 'content' => $content, 'error' => $error]);
        event(new PageActivity($generation->page, 'generation', ['id' => $generation->id, 'status' => $status]));
    }
}
