<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailchimp;

use App\Exceptions\Integrations\ConnectorFailed;
use App\Services\Integrations\Apps\Mailchimp\Nodes\AbstractMailchimpNode;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Options\HttpOptionsSource;
use App\Services\Integrations\Options\NodeOption;
use App\Services\Integrations\Options\NodeOptionsPage;
use App\Services\Integrations\Options\NodeOptionsQuery;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

/**
 * The account's audiences, an audience's segments and tags, recent campaigns and
 * templates. Mailchimp takes basic auth with the key as the password, and its
 * host comes from the data center the key ends with. It pages by offset.
 */
class MailchimpOptions extends HttpOptionsSource
{
    private const int PAGE_SIZE = 100;

    public function sources(): array
    {
        return ['mailchimp.audiences', 'mailchimp.segments', 'mailchimp.campaigns', 'mailchimp.templates'];
    }

    protected function appName(): string
    {
        return 'Mailchimp';
    }

    protected function http(NodeOptionsQuery $query): PendingRequest
    {
        return Http::withBasicAuth('flows', Cast::string($query->token))->acceptJson()->timeout(self::TIMEOUT_SECONDS);
    }

    public function load(string $source, NodeOptionsQuery $query): NodeOptionsPage
    {
        try {
            $base = AbstractMailchimpNode::baseUrl(Cast::string($query->token));
        } catch (InvalidArgumentException $exception) {
            throw new ConnectorFailed($exception->getMessage(), $exception->getCode(), $exception);
        }

        $offset = max(0, $this->intCursor($query, 0));

        return match ($source) {
            'mailchimp.segments' => $this->segments($query, $base, $offset),
            'mailchimp.campaigns' => $this->page($query, "{$base}/campaigns", 'campaigns', $offset, ['sort_field' => 'create_time', 'sort_dir' => 'DESC'], fn (array $item): NodeOption => new NodeOption(Cast::string($item['id']), Cast::string(data_get($item, 'settings.title') ?: data_get($item, 'settings.subject_line') ?: $item['id']), ucfirst(Cast::string($item['status'] ?? '')))),
            'mailchimp.templates' => $this->page($query, "{$base}/templates", 'templates', $offset, ['type' => 'user'], fn (array $item): NodeOption => new NodeOption(Cast::string($item['id']), $item['name'] ?? null)),
            default => $this->page($query, "{$base}/lists", 'lists', $offset, ['sort_field' => 'date_created', 'sort_dir' => 'DESC'], fn (array $item): NodeOption => new NodeOption(Cast::string(data_get($item, 'id')), data_get($item, 'name'), data_get($item, 'stats.member_count') !== null ? Cast::string(data_get($item, 'stats.member_count')).' members' : null)),
        };
    }

    /**
     * Tags and segments of the node's audience.
     */
    private function segments(NodeOptionsQuery $query, string $base, int $offset): NodeOptionsPage
    {
        $list = $query->configString('list_id');

        if ($list === null || preg_match('/^[0-9a-f]{10}$/i', $list) !== 1) {
            throw new ConnectorFailed('Choose an audience first.');
        }

        return $this->page($query, "{$base}/lists/{$list}/segments", 'segments', $offset, [], fn (array $item): NodeOption => new NodeOption(Cast::string($item['id']), $item['name'] ?? null, Cast::string($item['member_count'] ?? 0).' members'));
    }

    /**
     * One page of a collection, filtered by what was typed.
     *
     * @param  array<string, mixed>  $params
     * @param  callable(array<string, mixed>): NodeOption  $option
     */
    private function page(NodeOptionsQuery $query, string $url, string $key, int $offset, array $params, callable $option): NodeOptionsPage
    {
        $body = $this->getJson($query, $url, [...$params, 'count' => self::PAGE_SIZE, 'offset' => $offset, 'exclude_fields' => "_links,{$key}._links"]);
        $items = array_values(array_filter(Cast::rows($body[$key] ?? []), fn (array $item): bool => isset($item['id'])));
        $more = $offset + count($items) < Cast::int($body['total_items'] ?? 0);

        return new NodeOptionsPage(
            collect($items)->filter(fn (array $item): bool => $query->matches(Cast::string($item['name'] ?? ''), Cast::string(data_get($item, 'settings.title') ?? ''), Cast::string(data_get($item, 'settings.subject_line') ?? '')))->map($option),
            $more ? Cast::string($offset + self::PAGE_SIZE) : null,
        );
    }
}
