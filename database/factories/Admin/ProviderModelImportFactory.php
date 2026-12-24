<?php

declare(strict_types=1);

namespace Database\Factories\Admin;

use App\Enums\Admin\ProviderModelImportStatus;
use App\Models\Admin\ProviderModelImport;
use Illuminate\Database\Eloquent\Factories\Factory;
use Override;

/**
 * @extends Factory<ProviderModelImport>
 */
class ProviderModelImportFactory extends Factory
{
    #[Override]
    protected $model = ProviderModelImport::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'status' => ProviderModelImportStatus::Succeeded,
            'options' => ['mode' => 'auto'],
            'selection' => ['ids' => []],
            'reason' => 'Adding the new releases to the catalog',
            'total' => 0,
            'started_at' => now()->subMinute(),
            'finished_at' => now(),
        ];
    }
}
