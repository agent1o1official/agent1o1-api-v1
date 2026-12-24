<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Data\Ai\CredentialRef;
use App\Data\Ai\SourcePreference;
use App\Models\Ai\ModelCatalog;
use App\Models\Ai\ModelRoute;
use App\Services\Ai\Routing\RoutePlanner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Time how long planning where a model call runs takes, on this catalogue's real chains: with no key, a workspace key and a chosen source. Nothing is gated on the numbers. */
#[Signature('models:bench-routing {--iterations=5000 : Calls planned per case}')]
#[Description('Time call planning (p50 and p95 in microseconds) for this catalogue')]
final class BenchRoutingCommand extends Command
{
    /** Execute the console command. */
    public function handle(RoutePlanner $planner): int
    {
        $chains = [];

        foreach (ModelCatalog::query()->where('is_active', true)->with(['routes' => fn (HasMany $query): HasMany => $query->where('is_enabled', true)->orderBy('priority')])->get() as $model) {
            $routes = $model->routes;
            $first = $routes->first();

            if ($first instanceof ModelRoute) {
                $chains[] = [$routes->mapWithKeys(fn (ModelRoute $route): array => [$route->execution_provider => $route->execution_model_id])->all(), $first];
            }
        }

        if ($chains === []) {
            $this->components->warn('The catalogue has no enabled routes to plan.');

            return self::SUCCESS;
        }

        $iterations = max(1, (int) $this->option('iterations'));
        $rows = [];

        foreach (['automatic, no key' => 'none', 'automatic, workspace key' => 'key', 'chosen source' => 'chosen'] as $case => $mode) {
            $timings = [];

            for ($i = 0; $i < $iterations; $i++) {
                [$chain, $route] = $chains[$i % count($chains)];
                $provider = (string) array_key_first($chain);
                $credentials = $mode === 'key' ? [$provider => new CredentialRef('bench', $provider, false, null, null)] : [];
                $start = hrtime(true);
                $planner->plan($chain, $credentials, true, fn (string $provider): bool => true, fn (string $provider, string $model): bool => true, $mode === 'chosen' ? SourcePreference::platform($route->id) : null, $mode === 'chosen' ? $route->execution_provider : null);
                $timings[] = (hrtime(true) - $start) / 1000;
            }

            sort($timings);
            $rows[] = [$case, number_format($timings[(int) floor(count($timings) * 0.5)], 1), number_format($timings[(int) floor(count($timings) * 0.95)], 1)];
        }

        $this->table(['Case', 'p50 µs', 'p95 µs'], $rows);
        $this->line(sprintf('%d model(s), %d call(s) per case.', count($chains), $iterations));

        return self::SUCCESS;
    }
}
