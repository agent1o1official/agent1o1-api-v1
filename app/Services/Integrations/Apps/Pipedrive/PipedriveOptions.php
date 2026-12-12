<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Pipedrive;

use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Options\HttpOptionsSource;
use App\Services\Integrations\Options\NodeOption;
use App\Services\Integrations\Options\NodeOptionsPage;
use App\Services\Integrations\Options\NodeOptionsQuery;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * The account's users and pipelines, and the stages of the chosen pipeline (or of
 * all of them, as "Pipeline: Stage"). Pipedrive takes the API token in a header and
 * can't search, so a search filters what came back.
 */
class PipedriveOptions extends HttpOptionsSource
{
    private const string API = 'https://api.pipedrive.com/v1';

    public function sources(): array
    {
        return ['pipedrive.users', 'pipedrive.pipelines', 'pipedrive.stages'];
    }

    protected function appName(): string
    {
        return 'Pipedrive';
    }

    protected function http(NodeOptionsQuery $query): PendingRequest
    {
        return Http::withHeaders(['x-api-token' => Cast::string($query->token)])->acceptJson()->timeout(self::TIMEOUT_SECONDS);
    }

    public function load(string $source, NodeOptionsQuery $query): NodeOptionsPage
    {
        if ($source === 'pipedrive.stages') {
            $pipeline = trim(Cast::string($query->configString('pipeline_id')));
            $names = collect(Cast::rows($this->getJson($query, self::API.'/pipelines')['data'] ?? []))->filter(fn (array $row): bool => isset($row['id']))->mapWithKeys(fn (array $row): array => [Cast::string($row['id']) => Cast::string($row['name'] ?? $row['id'])]);
            $stages = collect(Cast::rows($this->getJson($query, self::API.'/stages', preg_match('/^\d+$/', $pipeline) === 1 ? ['pipeline_id' => $pipeline] : [])['data'] ?? []))
                ->filter(fn (array $stage): bool => isset($stage['id']) && $query->matches(Cast::string($stage['name'] ?? '')));

            return new NodeOptionsPage($stages->map(fn (array $stage): NodeOption => new NodeOption(Cast::string($stage['id']), Cast::string(preg_match('/^\d+$/', $pipeline) === 1 ? '' : ($names[Cast::string($stage['pipeline_id'] ?? '')] ?? '').': ').Cast::string($stage['name'] ?? $stage['id']))));
        }

        $users = $source === 'pipedrive.users';
        $items = collect(Cast::rows($this->getJson($query, self::API.($users ? '/users' : '/pipelines'))['data'] ?? []))
            ->filter(fn (array $item): bool => isset($item['id']) && ($users ? ($item['active_flag'] ?? true) : true) && $query->matches(Cast::string($item['name'] ?? ''), Cast::string($item['email'] ?? '')));

        return new NodeOptionsPage($items->map(fn (array $item): NodeOption => new NodeOption(Cast::string($item['id']), Cast::string($item['name'] ?? $item['id']), $users ? ($item['email'] ?? null) : null)));
    }
}
