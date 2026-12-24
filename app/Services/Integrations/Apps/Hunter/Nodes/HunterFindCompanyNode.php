<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Hunter\Nodes;

use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'hunter_find_company', category: 'hunter')]
class HunterFindCompanyNode extends AbstractHunterNode
{
    public function name(): string
    {
        return 'Hunter: Find Company';
    }

    public function description(): string
    {
        return 'Looks up a company from its domain: name, what it does, industry, size, location and social profiles.';
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['domain'],
            'properties' => [
                ...$this->credentialFields(),
                'domain' => Field::text('Company domain', 'e.g. acme.com.', 'acme.com'),
            ],
        ];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'found' => ['title' => 'Found', 'description' => 'True when Hunter knows the company.'],
                'name' => ['title' => 'Name', 'description' => 'The company’s name.'],
                'description' => ['title' => 'Description', 'description' => 'What the company does.'],
                'industry' => ['title' => 'Industry', 'description' => 'Its industry.'],
                'size' => ['title' => 'Size', 'description' => 'Its headcount range.'],
                'country' => ['title' => 'Country', 'description' => 'Where it is based.'],
                'city' => ['title' => 'City', 'description' => 'The city.'],
                'linkedin' => ['title' => 'LinkedIn', 'description' => 'Its LinkedIn page.'],
                'domain' => ['title' => 'Domain', 'description' => 'The domain looked up.'],
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $domain = $this->domain($config);
        $data = $this->data($this->call($context, $config, 'GET', self::API_URL.'/companies/find', query: ['domain' => $domain]));

        return [
            'found' => filled($data['name'] ?? null),
            'name' => $data['name'] ?? null,
            'description' => $data['description'] ?? null,
            'industry' => data_get($data, 'category.industry') ?? data_get($data, 'category.sector'),
            'size' => data_get($data, 'metrics.employeesRange') ?? data_get($data, 'metrics.employees'),
            'country' => data_get($data, 'geo.country'),
            'city' => data_get($data, 'geo.city'),
            'linkedin' => filled(data_get($data, 'linkedin.handle')) ? 'https://www.linkedin.com/'.ltrim(Cast::string(data_get($data, 'linkedin.handle')), '/') : null,
            'domain' => $domain,
        ];
    }
}
