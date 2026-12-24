<?php

declare(strict_types=1);

namespace Database\Factories\Admin;

use App\Models\Admin\ProviderModelSavedFilter;
use Illuminate\Database\Eloquent\Factories\Factory;
use Override;

/**
 * @extends Factory<ProviderModelSavedFilter>
 */
class ProviderModelSavedFilterFactory extends Factory
{
    #[Override]
    protected $model = ProviderModelSavedFilter::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['name' => 'Cheap tool-use models', 'filters' => ['tool_use' => true, 'max_input_price' => 1]];
    }
}
