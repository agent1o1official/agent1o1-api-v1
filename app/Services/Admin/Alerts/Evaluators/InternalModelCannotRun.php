<?php

declare(strict_types=1);

namespace App\Services\Admin\Alerts\Evaluators;

use App\Contracts\Admin\AlertEvaluator;
use App\Data\Admin\AlertSignal;
use App\Models\Admin\AlertRule;
use App\Models\Ai\ModelCatalog;
use App\Models\Ai\ModelRoute;
use App\Services\Admin\Models\Operations\ModelHealthReport;
use App\Services\Ai\Catalog\ModelCatalogResolver;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Builder;

/** Notice a built-in model, such as the one behind Orb, that is switched off or has no route the platform can run. */
final readonly class InternalModelCannotRun implements AlertEvaluator
{
    /** Get the rule type it answers. */
    public static function type(): string
    {
        return 'internal_model_cannot_run';
    }

    /**
     * Get the thresholds it uses when a rule doesn't set them.
     *
     * @return array<string, int|float>
     */
    public static function defaults(): array
    {
        return [];
    }

    /**
     * Look now.
     *
     * @return list<AlertSignal>
     */
    public function evaluate(AlertRule $rule): array
    {
        $required = ModelHealthReport::requiredInternalSlugs();
        $signals = [];

        foreach (ModelCatalog::query()->with('routes')->where(fn (Builder $query): Builder => $query->whereIn('slug', $required)->orWhere('is_internal', true))->get() as $model) {
            $slug = Cast::string($model->getAttribute('slug'));

            if (! $model->getAttribute('is_active')) {
                if (in_array($slug, $required, true)) {
                    $signals[] = new AlertSignal($slug, "The built-in model [{$slug}] is switched off, so the feature that uses it fails.", ['model' => $slug, 'reason' => 'inactive']);
                }

                continue;
            }

            $enabled = $model->routes->where('is_enabled', true);

            if ($enabled->contains(fn (ModelRoute $route): bool => ModelCatalogResolver::providerIsConfigured(Cast::string($route->getAttribute('execution_provider'))))) {
                continue;
            }

            $providers = array_values(array_unique(Cast::strings($enabled->pluck('execution_provider')->all())));
            $signals[] = new AlertSignal($slug, $providers === []
                ? "The built-in model [{$slug}] has no switched-on route, so it can't run."
                : "The built-in model [{$slug}] can't run: the platform has no key for ".implode(', ', $providers).'.', ['model' => $slug, 'providers' => $providers]);
        }

        return $signals;
    }
}
