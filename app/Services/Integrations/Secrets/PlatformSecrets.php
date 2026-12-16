<?php

declare(strict_types=1);

namespace App\Services\Integrations\Secrets;

use App\Models\Ai\AiEndpoint;
use Illuminate\Support\Arr;
use Throwable;

/**
 * Scrub the platform's own credentials and anything shaped like a key from text people can read, such as a failed step's error.
 */
final readonly class PlatformSecrets
{
    /**
     * A config entry whose last segment matches holds a credential.
     */
    private const string SECRET_KEY_PATTERN = '/(?:^|[_.-])(?:key|secret|token|password|access_key_id|secret_access_key|session_token|client_secret|webhook_secret|signing_secret)$/i';

    /**
     * Shorter values are defaults like `none` or a port, and replacing them would mangle ordinary text.
     */
    private const int MIN_LENGTH = 8;

    /**
     * Key-shaped strings, whoever's key they are.
     *
     * @var list<string>
     */
    private const array PATTERNS = [
        '/\bsk-[A-Za-z0-9_\-*.]{12,}/',
        '/\b(?:sk|pk|rk)_(?:live_|test_)?[A-Za-z0-9_*]{8,}/',
        '/\bAIza[0-9A-Za-z_\-]{20,}/',
        '/\bgsk_[A-Za-z0-9*]{16,}/',
        '/\bxai-[A-Za-z0-9*]{16,}/',
        '/\bhf_[A-Za-z0-9*]{16,}/',
        '/\bfw_[A-Za-z0-9*]{16,}/',
        '/\bgh[pousr]_[A-Za-z0-9]{20,}/',
        '/\bxox[abprs]-[A-Za-z0-9-]{10,}/',
        '/\bAKIA[0-9A-Z]{16}\b/',
        '/\bya29\.[A-Za-z0-9_\-.]{16,}/',
        '/\bBearer\s+[A-Za-z0-9_\-.~+\/=]{16,}/i',
    ];

    /**
     * A credential in a URL's query string: the name stays, the value goes.
     */
    private const string QUERY_PATTERN = '/([?&](?:key|api_key|apikey|api-key|access_token|token|secret|client_secret)=)[^&\s"\'<>]+/i';

    /**
     * Create a new service instance.
     */
    public function __construct(private SecretRedactor $redactor) {}

    /**
     * Scrub the platform's credentials, the given values and anything key-shaped from the text.
     *
     * @param  list<string>  $extraValues
     */
    public function redact(string $text, array $extraValues = []): string
    {
        if ($text === '') {
            return $text;
        }

        $text = $this->redactor->redactString($text, [...$extraValues, ...$this->values()]);
        $text = preg_replace(self::QUERY_PATTERN, '$1'.SecretRedactor::PLACEHOLDER, $text) ?? $text;

        return preg_replace(self::PATTERNS, SecretRedactor::PLACEHOLDER, $text) ?? $text;
    }

    /**
     * Get every credential the platform holds: config entries under a credential-like name and the operator's model endpoints.
     *
     * @return list<string>
     */
    public function values(): array
    {
        $values = [config()->string('app.key', '')];

        foreach (Arr::wrap(config('app.previous_keys', [])) as $previous) {
            if (is_string($previous)) {
                $values[] = $previous;
            }
        }

        foreach (Arr::dot(config()->all()) as $path => $value) {
            if (is_string($value) && preg_match(self::SECRET_KEY_PATTERN, (string) $path) === 1) {
                $values[] = $value;
            }
        }

        $values = [...$values, ...$this->endpointKeys()];

        return array_values(array_unique(array_filter($values, fn (string $value): bool => mb_strlen(trim($value)) >= self::MIN_LENGTH)));
    }

    /**
     * Get the keys of the operator's own model endpoints; a database that can't be read adds none.
     *
     * @return list<string>
     */
    private function endpointKeys(): array
    {
        try {
            return array_values(AiEndpoint::query()->whereNotNull('api_key')->get()
                ->map(fn (AiEndpoint $endpoint): string => (string) $endpoint->api_key)
                ->all());
        } catch (Throwable) {
            return [];
        }
    }
}
