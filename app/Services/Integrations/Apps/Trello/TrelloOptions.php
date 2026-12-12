<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Trello;

use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Options\HttpOptionsSource;
use App\Services\Integrations\Options\NodeOption;
use App\Services\Integrations\Options\NodeOptionsPage;
use App\Services\Integrations\Options\NodeOptionsQuery;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * The member's boards, and the lists, labels and members of the chosen board.
 * Trello takes the key and token in the query and can't search, so a search
 * filters what came back.
 */
class TrelloOptions extends HttpOptionsSource
{
    private const string API = 'https://api.trello.com/1';

    public function sources(): array
    {
        return ['trello.boards', 'trello.lists', 'trello.labels', 'trello.members'];
    }

    protected function appName(): string
    {
        return 'Trello';
    }

    protected function http(NodeOptionsQuery $query): PendingRequest
    {
        return Http::withQueryParameters(['key' => Cast::string($query->credentialData['app_key'] ?? ''), 'token' => Cast::string($query->token)])->acceptJson()->timeout(self::TIMEOUT_SECONDS);
    }

    public function load(string $source, NodeOptionsQuery $query): NodeOptionsPage
    {
        if ($source === 'trello.boards') {
            return $this->page($query, '/members/me/boards', ['filter' => 'open', 'fields' => 'id,name'], 'name');
        }

        $board = trim(Cast::string($query->configString('board_id')));

        if (preg_match('/^[A-Za-z0-9]+$/', $board) !== 1) {
            return new NodeOptionsPage([]);
        }

        return match ($source) {
            'trello.lists' => $this->page($query, "/boards/{$board}/lists", ['filter' => 'open', 'fields' => 'id,name'], 'name'),
            'trello.labels' => $this->page($query, "/boards/{$board}/labels", ['fields' => 'id,name,color', 'limit' => 1000], 'name', 'color'),
            default => $this->page($query, "/boards/{$board}/members", ['fields' => 'id,fullName,username'], 'fullName', 'username'),
        };
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function page(NodeOptionsQuery $query, string $path, array $params, string $label, ?string $detail = null): NodeOptionsPage
    {
        $items = collect($this->getJson($query, self::API.$path, $params))
            ->filter(fn (mixed $item): bool => is_array($item) && isset($item['id']) && $query->matches(Cast::string($item[$label] ?? ''), Cast::string($detail !== null ? ($item[$detail] ?? '') : '')));

        return new NodeOptionsPage($items->map(fn (array $item): NodeOption => new NodeOption(Cast::string($item['id']), Cast::string(($item[$label] ?? '') !== '' ? $item[$label] : ($detail !== null ? ($item[$detail] ?? $item['id']) : $item['id'])), $detail !== null && ($item[$detail] ?? '') !== '' && ($item[$label] ?? '') !== '' ? $item[$detail] : null)));
    }
}
