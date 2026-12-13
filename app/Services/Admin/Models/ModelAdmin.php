<?php

declare(strict_types=1);

namespace App\Services\Admin\Models;

use App\Enums\Ai\ModelPriceSource;
use App\Enums\Ai\ModelPriceStatus;
use App\Exceptions\Admin\AdminRefused;
use App\Models\Admin\SuperAdmin;
use App\Models\Ai\AiEndpoint;
use App\Models\Ai\AiProviderPause;
use App\Models\Ai\AiProviderSetting;
use App\Models\Ai\ModelPrice;
use App\Models\Ai\ModelPriceVersion;
use App\Models\Ai\ModelRoute;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Ai\Providers\AiProviderSettings;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * What super admins change about the AI models on offer: the catalogue, the routes that run each model, prices, operator endpoints and providers.
 *
 * Each change is audited; the models clear their own caches when saved.
 */
final readonly class ModelAdmin
{
    public function __construct(private AdminAudit $audit, private EndpointUrlGuard $urls) {}

    /**
     * Save a model or route, auditing what changed.
     *
     * @template T of Model
     *
     * @param  T  $model
     * @param  array<string, mixed>  $data
     *
     * @return T
     */
    public function save(SuperAdmin $actor, Model $model, array $data, string $action, ?string $reason = null): Model
    {
        $creating = ! $model->exists;
        $original = $model->getAttributes();
        $model->fill($data)->save();

        if ($creating) {
            $this->audit->record($actor, "{$action}.created", $model, null, $data, $reason);
        } else {
            $this->audit->recordChanges($actor, "{$action}.updated", $model, $original, $reason);
        }

        return $model;
    }

    /** Delete a route. */
    public function deleteRoute(SuperAdmin $actor, ModelRoute $route, string $reason): void
    {
        $this->audit->record($actor, 'models.route.deleted', $route, $route->only(['execution_provider', 'execution_model_id']), null, $reason);
        $route->delete();
    }

    /**
     * Set a model's price, closing the open version and opening a new one so charges already made keep the price they used.
     *
     * @param  array<string, mixed>  $data
     */
    public function setPrice(SuperAdmin $actor, array $data, string $reason): ModelPrice
    {
        return DB::transaction(function () use ($actor, $data, $reason): ModelPrice {
            $price = ModelPrice::query()->firstOrNew(['provider' => Cast::string($data['provider']), 'model_id' => Cast::string($data['model_id'])]);
            $before = $price->exists ? $this->rates($price) : null;
            $status = ModelPriceStatus::tryFrom(Cast::string($data['status'] ?? '')) ?? ModelPriceStatus::Verified;
            $price->fill([
                'input_per_mtok' => Cast::float($data['input_per_mtok']),
                'output_per_mtok' => Cast::float($data['output_per_mtok']),
                'cache_read_per_mtok' => isset($data['cache_read_per_mtok']) ? Cast::float($data['cache_read_per_mtok']) : null,
                'cache_write_per_mtok' => isset($data['cache_write_per_mtok']) ? Cast::float($data['cache_write_per_mtok']) : null,
                'long_context_threshold' => isset($data['long_context_threshold']) ? Cast::int($data['long_context_threshold']) : null,
                'long_input_per_mtok' => isset($data['long_input_per_mtok']) ? Cast::float($data['long_input_per_mtok']) : null,
                'long_output_per_mtok' => isset($data['long_output_per_mtok']) ? Cast::float($data['long_output_per_mtok']) : null,
                'source' => ModelPriceSource::from(Cast::string($data['source'])),
                'status' => $status,
                'verified_at' => $status === ModelPriceStatus::Verified ? now() : null,
                'verified_by' => $status === ModelPriceStatus::Verified ? $actor->email : null,
                'notes' => $data['notes'] ?? null,
                'checked_at' => now(),
            ])->save();

            $this->openVersion($price, $actor);
            $this->audit->record($actor, 'models.price.set', $price, $before, $this->rates($price), $reason);

            return $price;
        });
    }

    /** Mark a price verified without changing its rates. */
    public function verifyPrice(SuperAdmin $actor, ModelPrice $price, string $reason): ModelPrice
    {
        $price->fill(['status' => ModelPriceStatus::Verified, 'verified_at' => now(), 'verified_by' => $actor->email, 'checked_at' => now()])->save();
        $this->audit->record($actor, 'models.price.verified', $price, null, $this->rates($price), $reason);

        return $price;
    }

    /** Remove a price, closing its open version. */
    public function removePrice(SuperAdmin $actor, ModelPrice $price, string $reason): void
    {
        DB::transaction(function () use ($actor, $price, $reason): void {
            ModelPriceVersion::query()->where('model_price_id', $price->id)->whereNull('effective_to')->update(['effective_to' => now()]);
            $this->audit->record($actor, 'models.price.removed', $price, $this->rates($price), null, $reason);
            $price->delete();
        });
    }

    /**
     * Add or change an operator endpoint, refusing a URL that points somewhere it shouldn't.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AdminRefused
     */
    public function saveEndpoint(SuperAdmin $actor, AiEndpoint $endpoint, array $data): AiEndpoint
    {
        if (isset($data['base_url']) && ($problem = $this->urls->problem(Cast::string($data['base_url']))) !== null) {
            throw new AdminRefused($problem, 422, ['base_url' => [$problem]]);
        }

        if (array_key_exists('api_key', $data) && ($data['api_key'] === null || $data['api_key'] === '')) {
            unset($data['api_key']);
        }

        return $this->save($actor, $endpoint, $data, 'models.endpoint');
    }

    /** Delete an operator endpoint, refused while routes still use it. */
    public function deleteEndpoint(SuperAdmin $actor, AiEndpoint $endpoint, string $reason): void
    {
        if (ModelRoute::query()->where('execution_provider', $endpoint->getAttribute('slug'))->exists()) {
            throw new AdminRefused('Routes still run through this endpoint. Remove or move them first.', 409);
        }

        $this->audit->record($actor, 'models.endpoint.deleted', $endpoint, $endpoint->only(['slug', 'base_url']), null, $reason);
        $endpoint->delete();
    }

    /**
     * Change a provider's settings for workspaces.
     *
     * @param  array<string, mixed>  $data
     */
    public function setProvider(SuperAdmin $actor, string $provider, array $data): AiProviderSetting
    {
        $setting = AiProviderSetting::query()->firstOrNew(['provider' => $provider]);
        $setting = $this->save($actor, $setting, [...$data, 'updated_by' => $actor->id], 'models.provider');
        AiProviderSettings::forget();

        return $setting;
    }

    /** Stop routing calls to a provider, for an outage, until it is resumed. */
    public function pause(SuperAdmin $actor, string $provider, string $reason): AiProviderPause
    {
        $pause = AiProviderPause::query()->updateOrCreate(['provider' => $provider], ['reason' => $reason, 'paused_at' => now()]);
        $this->audit->record($actor, 'models.provider.paused', $pause, null, ['provider' => $provider], $reason);

        return $pause;
    }

    /** Route calls to a paused provider again. */
    public function resume(SuperAdmin $actor, string $provider, string $reason): void
    {
        $pause = AiProviderPause::query()->where('provider', $provider)->first();

        if ($pause instanceof AiProviderPause) {
            $this->audit->record($actor, 'models.provider.resumed', $pause, ['provider' => $provider], null, $reason);
            $pause->delete();
        }
    }

    /** Close the price's open version and open one with its current rates. */
    private function openVersion(ModelPrice $price, SuperAdmin $actor): void
    {
        $now = now();
        $latest = Cast::int(ModelPriceVersion::query()->where('provider', $price->provider)->where('model_id', $price->model_id)->max('version'));
        ModelPriceVersion::query()->where('model_price_id', $price->id)->whereNull('effective_to')->update(['effective_to' => $now]);
        ModelPriceVersion::query()->create([
            ...$price->only(['provider', 'model_id', 'input_per_mtok', 'output_per_mtok', 'cache_read_per_mtok', 'cache_write_per_mtok', 'long_context_threshold', 'long_input_per_mtok', 'long_output_per_mtok', 'status', 'source']),
            'model_price_id' => $price->id,
            'version' => $latest + 1,
            'changed_by' => $actor->email,
            'effective_from' => $now,
        ]);
    }

    /**
     * Get a price's rates for the audit log.
     *
     * @return array<string, mixed>
     */
    private function rates(ModelPrice $price): array
    {
        return $price->only(['provider', 'model_id', 'input_per_mtok', 'output_per_mtok', 'cache_read_per_mtok', 'cache_write_per_mtok', 'long_context_threshold', 'long_input_per_mtok', 'long_output_per_mtok']);
    }
}
