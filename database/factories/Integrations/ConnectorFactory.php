<?php

declare(strict_types=1);

namespace Database\Factories\Integrations;

use App\Enums\Integrations\ConnectorAuthType;
use App\Enums\Integrations\ConnectorCategory;
use App\Models\Integrations\Connector;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Connector>
 */
class ConnectorFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => fake()->unique()->slug(2),
            'name' => fake()->company(),
            'category' => ConnectorCategory::Productivity,
            'auth_type' => ConnectorAuthType::ApiKey,
            'fields' => [['name' => 'api_key', 'label' => 'API key', 'required' => true]],
        ];
    }

    /** Make it connect through OAuth. */
    public function oauth(): static
    {
        return $this->state([
            'auth_type' => ConnectorAuthType::OAuth2,
            'fields' => [],
            'oauth' => ['authorize_url' => 'https://provider.example.com/authorize', 'token_url' => 'https://provider.example.com/token', 'scopes' => ['read', 'write']],
        ]);
    }
}
