<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Discovery\Sources;

use App\Models\Ai\AiEndpoint;
use App\Services\Admin\Models\EndpointUrlGuard;
use RuntimeException;

/**
 * An operator endpoint's OpenAI-style `{base_url}/models`. The URL was typed
 * in by an operator, so it is checked by `EndpointUrlGuard` before every
 * read (the same check, and the same no-redirects rule, as the endpoint's
 * connection test and every model call to it): a host that now points at a
 * private address is refused unless the deployment allows it.
 */
class EndpointSource extends OpenAiCompatibleSource
{
    public function __construct(private readonly AiEndpoint $endpoint)
    {
        parent::__construct($endpoint->slug, ['driver' => 'endpoint', 'url' => rtrim($endpoint->base_url, '/').'/models', 'needs_key' => false]);
    }

    public function label(): string
    {
        return $this->endpoint->name;
    }

    public function isAvailable(): bool
    {
        return $this->endpoint->is_enabled && filled($this->endpoint->base_url);
    }

    public function fetch(): array
    {
        $problem = resolve(EndpointUrlGuard::class)->problem($this->endpoint->base_url);

        if ($problem !== null) {
            throw new RuntimeException($problem);
        }

        return $this->parse($this->request('bearer', $this->key())->withoutRedirecting()->get((string) $this->url())->throw()->json());
    }

    protected function key(): ?string
    {
        return filled($this->endpoint->api_key) ? $this->endpoint->api_key : null;
    }
}
