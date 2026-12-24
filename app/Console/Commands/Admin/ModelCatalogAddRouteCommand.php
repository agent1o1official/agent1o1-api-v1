<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Models\Ai\ModelCatalog;
use App\Services\Admin\Models\SuperAdminModelService;
use App\Services\Ai\Catalog\ModelCatalogResolver;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Add a route that runs a catalogue model, or change the priority or switch of one it has: the operator's way to change built-in models such as the assistant's. */
#[Signature('model-catalog:add-route
    {slug : The catalogue model to add the route to}
    {provider : A provider in config/ai.php or an operator endpoint, such as xkiro or anthropic}
    {model : The model id that provider expects}
    {--priority= : Lower is tried first; a new route goes last when not given}
    {--disabled : Save it switched off}')]
#[Description('Add or update a route that runs a model catalogue entry')]
final class ModelCatalogAddRouteCommand extends Command
{
    /** Execute the console command. */
    public function handle(SuperAdminModelService $models): int
    {
        $slug = (string) $this->argument('slug');
        $provider = (string) $this->argument('provider');
        $model = ModelCatalog::query()->where('slug', $slug)->first();

        if (! $model instanceof ModelCatalog) {
            $this->components->error("No catalogue model is called [{$slug}].");

            return self::FAILURE;
        }

        if (! in_array($provider, $models->knownProviders(), true)) {
            $this->components->error("[{$provider}] is not a provider this app knows. Known: ".implode(', ', $models->knownProviders()).'.');

            return self::FAILURE;
        }

        $priority = $this->option('priority');
        $route = $model->routes()->firstOrNew(['execution_provider' => $provider, 'execution_model_id' => (string) $this->argument('model')]);
        $route->fill([
            'priority' => is_numeric($priority) ? (int) $priority : ($route->exists ? $route->priority : Cast::int($model->routes()->max('priority')) + 1),
            'is_enabled' => ! $this->option('disabled'),
        ])->save();
        ModelCatalogResolver::forgetAll();

        $this->components->info("Route {$provider}:{$route->execution_model_id} saved for [{$model->slug}], priority {$route->priority}, ".($route->is_enabled ? 'on' : 'off').'.');

        if ($route->is_enabled && ! ModelCatalogResolver::providerIsConfigured($provider)) {
            $this->components->warn("The platform has no key for [{$provider}], or it is paused, so this route is skipped until it has one.");
        }

        return self::SUCCESS;
    }
}
