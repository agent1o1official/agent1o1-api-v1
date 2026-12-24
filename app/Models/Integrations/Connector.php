<?php

declare(strict_types=1);

namespace App\Models\Integrations;

use App\Concerns\TracksAdminEdits;
use App\Enums\Integrations\ConnectorAuthType;
use App\Enums\Integrations\ConnectorCategory;
use Database\Factories\Integrations\ConnectorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

/**
 * An app accounts can be connected to: how it is connected, and the fields or OAuth settings that takes.
 *
 * @property ConnectorAuthType $auth_type
 * @property ConnectorCategory $category
 * @property list<array{name: string, label?: string, required?: bool, type?: string}> $fields
 * @property ?array{authorize_url: string, token_url: string, scopes?: list<string>, scope_separator?: string, authorize_params?: array<string, string>, token_auth?: string} $oauth
 */
#[Fillable(['key', 'name', 'description', 'icon', 'color', 'category', 'auth_type', 'fields', 'oauth', 'is_active', 'is_featured', 'sort_order'])]
class Connector extends Model
{
    /** @use HasFactory<ConnectorFactory> */
    use HasFactory, HasUuids, TracksAdminEdits;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'description' => null,
        'icon' => null,
        'color' => null,
        'oauth' => null,
    ];

    /** Determine whether accounts connect through OAuth. */
    public function isOAuth(): bool
    {
        return $this->auth_type === ConnectorAuthType::OAuth2;
    }

    /** Get a setting of the app's OAuth app, from config('connectors'). */
    public function oauthClient(string $key): ?string
    {
        $value = config("connectors.{$this->key}.{$key}");

        return is_string($value) && $value !== '' ? $value : null;
    }

    /** Determine whether accounts can be connected on this server: an OAuth app needs its id and secret. */
    public function isConfigured(): bool
    {
        return ! $this->isOAuth() || ($this->oauthClient('client_id') !== null && $this->oauthClient('client_secret') !== null);
    }

    /**
     * Get the labels of required fields the data leaves empty.
     *
     * @param  array<string, mixed>  $data
     *
     * @return list<string>
     */
    public function missingFields(array $data): array
    {
        $missing = [];

        foreach ($this->fields as $field) {
            $value = $data[$field['name']] ?? null;

            if (($field['required'] ?? false) && (! is_scalar($value) || trim((string) $value) === '')) {
                $missing[] = $field['label'] ?? $field['name'];
            }
        }

        return $missing;
    }

    /**
     * Get the accounts connected to it.
     *
     * @return HasMany<ConnectorCredential, $this>
     */
    public function credentials(): HasMany
    {
        return $this->hasMany(ConnectorCredential::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'auth_type' => ConnectorAuthType::class,
            'category' => ConnectorCategory::class,
            'fields' => 'array',
            'oauth' => 'array',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
            'sort_order' => 'integer',
        ];
    }
}
