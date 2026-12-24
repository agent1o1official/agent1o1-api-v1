<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\BraveSearch\Nodes;

use App\Contracts\Integrations\DeclaresEffect;
use App\Contracts\Integrations\DeclaresOutputSchema;
use App\Contracts\Integrations\Node;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\CallsApiKeyService;
use App\Services\Integrations\Nodes\Field;
use InvalidArgumentException;

/**
 * Shared by the Brave Search nodes: the key goes in the X-Subscription-Token
 * header, and a search needs a query and optionally a country, language,
 * freshness window and safe-search level.
 */
abstract class AbstractBraveSearchNode implements DeclaresEffect, DeclaresOutputSchema, Node
{
    use CallsApiKeyService;

    protected const string API_URL = 'https://api.search.brave.com/res/v1';

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    protected function serviceName(): string
    {
        return 'Brave Search';
    }

    protected function authenticate(string $key, array $headers, array $query): array
    {
        return [[...$headers, 'X-Subscription-Token' => $key], $query];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function searchFields(): array
    {
        return [
            ...$this->credentialFields(),
            'query' => Field::text('Search for', 'What to search for. Use {{templates}} to take it from an earlier step.', 'best project management tools'),
            'count' => Field::integer('Most results', null, 10, 1, 20),
            'country' => Field::advanced(Field::text('Country', 'A two-letter country code to favour, e.g. US or GB.', 'US')),
            'language' => Field::advanced(Field::text('Language', 'A language code for the results, e.g. en.', 'en')),
            'freshness' => Field::advanced(Field::select('Published', ['any' => 'Any time', 'pd' => 'Past day', 'pw' => 'Past week', 'pm' => 'Past month', 'py' => 'Past year'], null, 'any')),
            'safesearch' => Field::advanced(Field::select('Safe search', ['off' => 'Off', 'moderate' => 'Moderate', 'strict' => 'Strict'], null, 'moderate')),
        ];
    }

    /**
     * @param  array<string, mixed>  $config
     *
     * @return array<string, mixed>
     */
    protected function searchQuery(array $config): array
    {
        $query = trim(Cast::string($config['query'] ?? ''));

        if ($query === '') {
            throw new InvalidArgumentException('What to search for is empty.');
        }

        if (mb_strlen($query) > 400) {
            throw new InvalidArgumentException('The search is too long (the limit is 400 characters).');
        }

        $freshness = Cast::string($config['freshness'] ?? 'any');

        return [
            'q' => $query,
            'count' => max(1, min(20, Cast::int($config['count'] ?? 10))),
            'country' => filled($config['country'] ?? null) ? strtoupper(trim(Cast::string($config['country']))) : null,
            'search_lang' => filled($config['language'] ?? null) ? strtolower(trim(Cast::string($config['language']))) : null,
            'freshness' => in_array($freshness, ['pd', 'pw', 'pm', 'py'], true) ? $freshness : null,
            'safesearch' => in_array($config['safesearch'] ?? 'moderate', ['off', 'moderate', 'strict'], true) ? $config['safesearch'] ?? 'moderate' : 'moderate',
        ];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'results' => ['title' => 'Results', 'description' => 'Each result: title, url, description, age and source.'],
                'urls' => ['title' => 'Addresses', 'description' => 'Just the web addresses, as a list.'],
                'count' => ['title' => 'Count', 'description' => 'How many results came back.'],
                'query' => ['title' => 'Search', 'description' => 'What was searched for.'],
            ],
        ];
    }

    /**
     * @param  array<int, mixed>  $items
     *
     * @return array<string, mixed>
     */
    protected function shape(array $items, string $query): array
    {
        $results = array_values(array_filter(array_map(fn (mixed $item): ?array => is_array($item) && filled($item['url'] ?? null) ? [
            'title' => trim(strip_tags(Cast::string($item['title'] ?? ''))),
            'url' => Cast::string($item['url']),
            'description' => trim(html_entity_decode(strip_tags(Cast::string($item['description'] ?? '')), ENT_QUOTES | ENT_HTML5)),
            'age' => $item['age'] ?? $item['page_age'] ?? null,
            'source' => (data_get($item, 'meta_url.hostname') ?? data_get($item, 'profile.name') ?? parse_url(Cast::string(data_get($item, 'url')), PHP_URL_HOST)) ?: null,
        ] : null, $items)));

        return ['results' => $results, 'urls' => array_column($results, 'url'), 'count' => count($results), 'query' => $query];
    }
}
