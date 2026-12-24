<?php

declare(strict_types=1);

namespace Database\Factories\Admin;

use App\Enums\Admin\ProviderModelSyncStatus;
use App\Models\Admin\ProviderModelSync;
use Illuminate\Database\Eloquent\Factories\Factory;
use Override;

/**
 * @extends Factory<ProviderModelSync>
 */
class ProviderModelSyncFactory extends Factory
{
    #[Override]
    protected $model = ProviderModelSync::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'provider' => 'openai',
            'status' => ProviderModelSyncStatus::Succeeded,
            'trigger' => 'manual',
            'found_count' => 10,
            'new_count' => 0,
            'changed_count' => 0,
            'missing_count' => 0,
            'started_at' => now()->subMinute(),
            'finished_at' => now(),
        ];
    }

    public function failed(string $error = 'The provider answered HTTP 500.'): static
    {
        return $this->state(fn (): array => ['status' => ProviderModelSyncStatus::Failed, 'error' => $error]);
    }

    public function running(): static
    {
        return $this->state(fn (): array => ['status' => ProviderModelSyncStatus::Running, 'finished_at' => null]);
    }
}
