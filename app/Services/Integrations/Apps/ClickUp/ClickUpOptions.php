<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ClickUp;

use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Options\HttpOptionsSource;
use App\Services\Integrations\Options\NodeOption;
use App\Services\Integrations\Options\NodeOptionsPage;
use App\Services\Integrations\Options\NodeOptionsQuery;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * The workspaces, and the spaces, folders and lists below them, each narrowing
 * the next. ClickUp takes the token in the Authorization header as it is and
 * can't search, so a search filters what came back.
 */
class ClickUpOptions extends HttpOptionsSource
{
    private const string API = 'https://api.clickup.com/api/v2';

    public function sources(): array
    {
        return ['clickup.workspaces', 'clickup.spaces', 'clickup.folders', 'clickup.lists'];
    }

    protected function appName(): string
    {
        return 'ClickUp';
    }

    protected function http(NodeOptionsQuery $query): PendingRequest
    {
        return Http::withHeaders(['Authorization' => Cast::string($query->token)])->acceptJson()->timeout(self::TIMEOUT_SECONDS);
    }

    public function load(string $source, NodeOptionsQuery $query): NodeOptionsPage
    {
        [$path, $key] = match ($source) {
            'clickup.workspaces' => ['/team', 'teams'],
            'clickup.spaces' => [$this->under($query, 'workspace_id', '/team/%s/space'), 'spaces'],
            'clickup.folders' => [$this->under($query, 'space_id', '/space/%s/folder'), 'folders'],
            default => [$this->under($query, 'folder_id', '/folder/%s/list') ?? $this->under($query, 'space_id', '/space/%s/list'), 'lists'],
        };

        if ($path === null) {
            return new NodeOptionsPage([]);
        }

        $items = collect(Cast::rows($this->getJson($query, self::API.$path, $source === 'clickup.workspaces' ? [] : ['archived' => 'false'])[$key] ?? []))
            ->filter(fn (array $item): bool => isset($item['id']) && $query->matches(Cast::string($item['name'] ?? '')));

        return new NodeOptionsPage($items->map(fn (array $item): NodeOption => new NodeOption(Cast::string($item['id']), Cast::string($item['name'] ?? $item['id']))));
    }

    /**
     * A path with the numeric config value `$key` put in, or null when it is not one.
     */
    private function under(NodeOptionsQuery $query, string $key, string $template): ?string
    {
        $value = trim(Cast::string($query->configString($key)));

        return preg_match('/^\d+$/', $value) === 1 ? sprintf($template, $value) : null;
    }
}
