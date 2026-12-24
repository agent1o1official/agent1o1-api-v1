<?php

declare(strict_types=1);

namespace Database\Factories\Admin;

use App\Models\Admin\ProviderModelImportRule;
use Illuminate\Database\Eloquent\Factories\Factory;
use Override;

/**
 * @extends Factory<ProviderModelImportRule>
 */
class ProviderModelImportRuleFactory extends Factory
{
    #[Override]
    protected $model = ProviderModelImportRule::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'New Anthropic models',
            'filter' => ['brand' => ['anthropic']],
            'options' => ['mode' => 'auto'],
            'is_enabled' => true,
        ];
    }

    public function disabled(): static
    {
        return $this->state(fn (): array => ['is_enabled' => false]);
    }
}
