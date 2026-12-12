<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Ai\ModelPriceSource;
use App\Enums\Ai\ModelPriceStatus;
use App\Models\Ai\ModelPrice;
use Illuminate\Database\Seeder;

/**
 * Create the starting prices, each with its first version; prices already there are left alone.
 *
 * These are best-effort list prices, marked unverified until checked against each vendor.
 */
class ModelPriceSeeder extends Seeder
{
    /** @var array<string, array{input: float, output: float}> */
    private const array PRICES = [
        'openai:gpt-4o' => ['input' => 2.50, 'output' => 10.00],
        'openai:gpt-4o-mini' => ['input' => 0.15, 'output' => 0.60],
        'openai:text-embedding-3-small' => ['input' => 0.02, 'output' => 0.00],
        'openai:text-embedding-3-large' => ['input' => 0.13, 'output' => 0.00],
        'gemini:gemini-embedding-2' => ['input' => 0.15, 'output' => 0.00],
        'anthropic:claude-haiku-4-5-20251001' => ['input' => 1.00, 'output' => 5.00],
        'fireworks:accounts/fireworks/models/llama-v3p1-405b-instruct' => ['input' => 3.00, 'output' => 3.00],
    ];

    /** Seed the prices. */
    public function run(): void
    {
        foreach (self::PRICES as $key => $rates) {
            [$provider, $model] = explode(':', $key, 2);

            $price = ModelPrice::query()->firstOrCreate(['provider' => $provider, 'model_id' => $model], [
                'input_per_mtok' => $rates['input'],
                'output_per_mtok' => $rates['output'],
                'source' => ModelPriceSource::Estimate,
                'status' => ModelPriceStatus::Unverified,
            ]);

            if ($price->wasRecentlyCreated) {
                $price->versions()->create([
                    'provider' => $provider,
                    'model_id' => $model,
                    'version' => 1,
                    'input_per_mtok' => $rates['input'],
                    'output_per_mtok' => $rates['output'],
                    'status' => ModelPriceStatus::Unverified,
                    'source' => ModelPriceSource::Estimate,
                    'effective_from' => now(),
                ]);
            }
        }
    }
}
