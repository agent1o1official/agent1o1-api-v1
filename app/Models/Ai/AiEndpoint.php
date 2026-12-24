<?php

declare(strict_types=1);

namespace App\Models\Ai;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Override;

/**
 * An OpenAI-compatible endpoint an admin added, such as a self-hosted model server; routes use its slug as their provider.
 *
 * @property ?string $api_key
 * @property ?CarbonImmutable $last_checked_at
 */
#[Fillable(['slug', 'name', 'base_url', 'api_key', 'is_enabled', 'workspace_requests_per_minute', 'total_requests_per_minute', 'notes'])]
#[Hidden(['api_key'])]
class AiEndpoint extends Model
{
    use HasUuids;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'api_key' => null,
        'is_enabled' => true,
        'workspace_requests_per_minute' => null,
        'total_requests_per_minute' => null,
        'notes' => null,
        'last_checked_at' => null,
        'last_check_ok' => null,
        'last_check_message' => null,
    ];

    /**
     * Get the Laravel AI provider config it is registered with.
     *
     * @return array{driver: string, url: string, key: string, operator_endpoint: true}
     */
    public function providerConfig(): array
    {
        return ['driver' => 'openai-compatible', 'url' => $this->base_url, 'key' => $this->api_key ?? 'none', 'operator_endpoint' => true];
    }

    /**
     * Get its request limits per minute, for each workspace and in total; null when it has none.
     *
     * @return ?array{workspace: ?int, total: ?int}
     */
    public function rateLimits(): ?array
    {
        return $this->workspace_requests_per_minute === null && $this->total_requests_per_minute === null
            ? null
            : ['workspace' => $this->workspace_requests_per_minute, 'total' => $this->total_requests_per_minute];
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'is_enabled' => 'boolean',
            'workspace_requests_per_minute' => 'integer',
            'total_requests_per_minute' => 'integer',
            'last_checked_at' => 'datetime',
            'last_check_ok' => 'boolean',
        ];
    }

    /** Get the cache key counting today's calls to an endpoint that its limits turned away. */
    public static function rejectedKey(string $slug): string
    {
        return 'endpoint-rejected:'.today()->toDateString().":{$slug}";
    }

    /** Get how many calls its limits turned away today. */
    public function rejectedToday(): int
    {
        $count = Cache::get(self::rejectedKey($this->slug), 0);

        return is_int($count) ? $count : 0;
    }
}
