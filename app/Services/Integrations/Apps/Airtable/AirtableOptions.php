<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Airtable;

use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Options\HttpOptionsSource;
use App\Services\Integrations\Options\NodeOption;
use App\Services\Integrations\Options\NodeOptionsPage;
use App\Services\Integrations\Options\NodeOptionsQuery;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * The bases the token can see, and the tables of the chosen base. Airtable takes a
 * bearer token and pages bases with an offset; it can't search, so a search
 * filters the page.
 */
class AirtableOptions extends HttpOptionsSource
{
    private const string API = 'https://api.airtable.com/v0/meta/bases';

    public function sources(): array
    {
        return ['airtable.bases', 'airtable.tables'];
    }

    protected function appName(): string
    {
        return 'Airtable';
    }

    protected function http(NodeOptionsQuery $query): PendingRequest
    {
        return Http::withToken(Cast::string($query->token))->acceptJson()->timeout(self::TIMEOUT_SECONDS);
    }

    public function load(string $source, NodeOptionsQuery $query): NodeOptionsPage
    {
        if ($source === 'airtable.tables') {
            $base = trim(Cast::string($query->configString('base_id')));

            if (preg_match('/^app[A-Za-z0-9]+$/', $base) !== 1) {
                return new NodeOptionsPage([]);
            }

            $tables = collect(Cast::rows($this->getJson($query, self::API."/{$base}/tables")['tables'] ?? []))
                ->filter(fn (array $table): bool => isset($table['id']) && $query->matches(Cast::string($table['name'] ?? '')));

            return new NodeOptionsPage($tables->map(fn (array $table): NodeOption => new NodeOption(Cast::string($table['id']), Cast::string($table['name'] ?? $table['id']))));
        }

        $body = $this->getJson($query, self::API, $query->cursor !== null ? ['offset' => $query->cursor] : []);
        $bases = collect(Cast::rows($body['bases'] ?? []))->filter(fn (array $base): bool => isset($base['id']) && $query->matches(Cast::string($base['name'] ?? '')));

        return new NodeOptionsPage(
            $bases->map(fn (array $base): NodeOption => new NodeOption(Cast::string($base['id']), Cast::string($base['name'] ?? $base['id']))),
            isset($body['offset']) ? Cast::string($body['offset']) : null,
        );
    }
}
