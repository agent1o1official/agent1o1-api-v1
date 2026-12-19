<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleMaps\Nodes;

use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'google_maps_search_places', category: 'maps_platform')]
class GoogleMapsSearchPlacesNode extends AbstractGoogleMapsNode
{
    public function name(): string
    {
        return 'Google Maps: Search Places';
    }

    public function description(): string
    {
        return 'Finds businesses and places from a search like “dentists in Leeds”, with their address, phone, website and rating.';
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['query'],
            'properties' => [
                ...$this->credentialFields(),
                'query' => Field::text('Search for', 'What and where, as you would type it into Google Maps.', 'coffee shops near King’s Cross, London'),
                'max_results' => Field::integer('Most places', null, 10, 1, 20),
                'min_rating' => Field::advanced(Field::integer('Lowest rating', 'Skip places rated below this (1 to 5).', null, 1, 5)),
                'open_now' => Field::advanced(Field::boolean('Open now only')),
                'language' => Field::advanced(Field::text('Language', 'A language code for the results, e.g. en.', 'en')),
            ],
        ];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'places' => ['title' => 'Places', 'description' => 'Each: id, name, address, latitude, longitude, rating, reviews, website, phone, maps_url, status, category and types.'],
                'count' => ['title' => 'Count', 'description' => 'How many places were returned.'],
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $query = trim(Cast::string($config['query'] ?? ''));

        if ($query === '') {
            throw new InvalidArgumentException('What to search for is empty.');
        }

        $body = $this->call($context, $config, 'POST', self::PLACES_URL.'/places:searchText', array_filter([
            'textQuery' => mb_substr($query, 0, 300),
            'maxResultCount' => max(1, min(20, Cast::int($config['max_results'] ?? 10))),
            'minRating' => filled($config['min_rating'] ?? null) ? max(1, min(5, Cast::int($config['min_rating']))) : null,
            'openNow' => (bool) ($config['open_now'] ?? false) ?: null,
            'languageCode' => filled($config['language'] ?? null) ? strtolower(trim(Cast::string($config['language']))) : null,
        ], fn (mixed $value): bool => $value !== null), headers: ['X-Goog-FieldMask' => self::PLACE_FIELDS]);

        $places = array_map(fn (mixed $place): array => $this->shapePlace(Cast::array($place)), (array) ($body['places'] ?? []));

        return ['places' => $places, 'count' => count($places)];
    }
}
