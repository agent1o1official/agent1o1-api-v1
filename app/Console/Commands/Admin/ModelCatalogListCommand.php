<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Models\Ai\ModelCatalog;
use App\Models\Ai\ModelRoute;
use App\Services\Ai\Catalog\ModelCatalogResolver;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** List every model in the catalogue with the routes that run it, in the order they are tried, and which can run now. */
#[Signature('model-catalog:list')]
#[Description('List each model catalogue entry and its routes, in the order they are tried')]
final class ModelCatalogListCommand extends Command
{
    /** Execute the console command. */
    public function handle(): int
    {
        $catalog = ModelCatalog::query()->with('routes')->orderBy('sort_order')->orderBy('slug')->get();

        if ($catalog->isEmpty()) {
            $this->components->warn('The model catalogue is empty. Run `php artisan setup:catalog:sync --only=model-catalog`.');

            return self::SUCCESS;
        }

        foreach ($catalog as $model) {
            $this->line("<fg=cyan;options=bold>{$model->slug}</> ({$model->display_name}): ".($model->isRetired() ? 'off' : 'on').($model->is_internal ? ', internal' : ''));

            if ($model->routes->isEmpty()) {
                $this->line('  <fg=yellow>no routes: it can\'t run</>');
            }

            foreach ($model->routes->sortBy('priority') as $route) {
                /** @var ModelRoute $route */
                $runnable = ModelCatalogResolver::providerIsConfigured($route->execution_provider);
                $this->line("  [{$route->priority}] {$route->execution_provider}:{$route->execution_model_id}: ".($route->is_enabled ? 'on' : 'off').($route->is_enabled && ! $runnable ? ' <fg=yellow>(no key, or paused)</>' : ''));
            }
        }

        return self::SUCCESS;
    }
}
