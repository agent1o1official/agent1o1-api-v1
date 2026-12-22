<?php

declare(strict_types=1);

namespace App\Services\Workflows\Builder;

use App\Data\Ai\AiCallRequest;
use App\Exceptions\Ai\ModelUnavailable;
use App\Models\Ai\ModelCatalog;
use App\Models\Workflows\WorkflowBuilderSession;
use App\Services\Ai\Calls\AiCalls;
use App\Services\Ai\Catalog\WorkspaceModels;
use App\Services\Ai\Catalog\WorkspaceModelView;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Which model a builder turn runs on: the member's pick when the workspace allows it, else the assistant's own. */
final readonly class BuilderModels
{
    public function __construct(
        private WorkspaceModels $models,
        private AiCalls $calls,
    ) {}

    /**
     * Make a charged AI call for a session on the first model that can be routed.
     *
     * @template TResult
     *
     * @param  Closure(array<string, string>): TResult  $call
     *
     * @return array{0: TResult, 1: string} the result and the slug that answered
     *
     * @throws ModelUnavailable
     */
    public function call(WorkflowBuilderSession $session, ?string $userId, ?ModelCatalog $picked, ?Model $chargedFor, string $reason, Closure $call): array
    {
        $unavailable = null;

        foreach ($this->slugsFor($picked, $session->workspace_id) as $slug) {
            try {
                $outcome = $this->calls->run(new AiCallRequest($session->workspace, 'workflow_builder', userId: $userId, model: $slug, chargedFor: $chargedFor, reason: $reason), $call);

                return [$outcome->result, $slug];
            } catch (ModelUnavailable $exception) {
                $unavailable = $exception;
            }
        }

        throw $unavailable ?? new RuntimeException('No model can answer the workflow builder.');
    }

    /** Get the assistant's own catalogue slug. */
    public function assistantSlug(): string
    {
        return config()->string('workflows.builder.model_catalog');
    }

    /**
     * Get the slugs to try, the pick first.
     *
     * @return list<string>
     */
    public function slugsFor(?ModelCatalog $picked, string $workspaceId): array
    {
        $assistant = $this->assistantSlug();

        return $picked instanceof ModelCatalog && $picked->slug !== $assistant && $this->models->allows($workspaceId, $picked->id)
            ? [$picked->slug, $assistant]
            : [$assistant];
    }

    /** Determine whether any model can answer the member: the assistant's own, or one they can pick. */
    public function isAvailableFor(string $workspaceId, string $userId): bool
    {
        $view = WorkspaceModelView::forMember($workspaceId, $userId);
        $assistant = $this->assistantSlug();

        return ModelCatalog::query()
            ->with(['minPlan', 'routes' => fn (HasMany $query): HasMany => $query->where('is_enabled', true)])
            ->where('is_active', true)
            ->where(fn (Builder $query): Builder => $query->where('is_internal', false)->orWhere('slug', $assistant))
            ->get()
            ->contains(function (ModelCatalog $entry) use ($view, $assistant): bool {
                $described = $view->describe($entry);

                return $entry->slug === $assistant
                    ? $entry->routes->isNotEmpty() && in_array($described['unavailable_reason'], [null, 'not_allowed', 'plan_required'], true)
                    : $described['is_available'] === true;
            });
    }

    /**
     * Refuse a turn no model can answer.
     *
     * @throws ValidationException
     */
    public function assertAvailableFor(string $workspaceId, string $userId): void
    {
        if (! $this->isAvailableFor($workspaceId, $userId)) {
            throw ValidationException::withMessages(['model' => 'No AI model is available for the workflow builder. Connect an AI provider key to use the assistant.']);
        }
    }

    /** Get the catalogue entry for a slug. */
    public function entry(string $slug): ?ModelCatalog
    {
        return ModelCatalog::query()->where('slug', $slug)->first();
    }
}
