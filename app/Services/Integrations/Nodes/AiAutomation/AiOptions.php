<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes\AiAutomation;

use App\Contracts\Integrations\OptionsSource;
use App\Enums\Ai\ModelSourceUnavailable;
use App\Models\Ai\ModelCatalog;
use App\Services\Ai\Catalog\WorkspaceModelView;
use App\Services\Integrations\Options\NodeOption;
use App\Services\Integrations\Options\NodeOptionsPage;
use App\Services\Integrations\Options\NodeOptionsQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Load the models AI steps can pick, and the sources a picked model can run on. */
final class AiOptions implements OptionsSource
{
    public function sources(): array
    {
        return ['ai.models', 'ai.model_sources'];
    }

    /** Load one page of choices. */
    public function load(string $source, NodeOptionsQuery $query): NodeOptionsPage
    {
        return $source === 'ai.models' ? $this->models($query) : $this->modelSources($query);
    }

    /** List the active, public models in catalogue order. */
    private function models(NodeOptionsQuery $query): NodeOptionsPage
    {
        $models = ModelCatalog::query()
            ->where('is_active', true)
            ->where('is_internal', false)
            ->when($query->search, fn (Builder $models, string $search): Builder => $models->whereLike('display_name', '%'.addcslashes($search, '\\%_').'%'))
            ->orderBy('sort_order')
            ->orderBy('display_name')
            ->get(['slug', 'display_name', 'brand']);

        return new NodeOptionsPage($models->map(fn (ModelCatalog $model): NodeOption => new NodeOption($model->slug, $model->display_name, $model->brand)));
    }

    /** List where the picked model can run, as the model picker shows it; an unavailable source says why. */
    private function modelSources(NodeOptionsQuery $query): NodeOptionsPage
    {
        $slug = $query->configString('model_catalog_slug');
        $model = $slug === null ? null : ModelCatalog::query()->with(['routes' => fn (HasMany $routes): HasMany => $routes->where('is_enabled', true)])->where('slug', $slug)->first();

        if ($model === null) {
            return new NodeOptionsPage([]);
        }

        $sources = array_filter(WorkspaceModelView::forMember($query->workspace->id, $query->user->id)->sources($model), fn (array $source): bool => $query->matches($source['label']));

        return new NodeOptionsPage(array_map(fn (array $source): NodeOption => new NodeOption(
            $source['id'],
            $source['label'],
            $source['is_available'] ? null : ModelSourceUnavailable::tryFrom($source['unavailable_reason'] ?? '')?->message(),
        ), array_values($sources)));
    }
}
