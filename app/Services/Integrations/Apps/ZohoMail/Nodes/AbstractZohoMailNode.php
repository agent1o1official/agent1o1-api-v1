<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoMail\Nodes;

use App\Contracts\Integrations\DeclaresEffect;
use App\Contracts\Integrations\Node;
use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Credentials\CrmAccessTokens;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\UsesConnectedAccount;
use App\Services\Integrations\Nodes\Field;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;
use stdClass;

/**
 * Shared request, error handling, validation and result shaping for the Zoho Mail
 * node family. Mail shares the Zoho login of the other Zoho apps (see
 * `CrmAccessTokens`) and is called at the data center's `mail` address. Everything
 * sits under an account id: the connection's optional `account_id`, or the first
 * account the login can see. Answers are `{"status": {...}, "data": ...}`; a list
 * pages with `start` (from 1) and `limit` (at most 200). Ids are long numbers.
 */
abstract class AbstractZohoMailNode implements DeclaresEffect, Node
{
    use UsesConnectedAccount;

    /**
     * Call Zoho Mail and return the decoded body.
     *
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $query  null values are dropped
     * @param  array<string, mixed>|null  $body
     *
     * @return array<string, mixed>
     *
     * @throws RuntimeException
     */
    protected function mail(NodeContext $context, array $config, string $method, string $path, array $query = [], ?array $body = null): array
    {
        $response = $this->mailRaw($context, $config, $method, $path, $query, $body);

        $this->assertOk($response);

        return Cast::array($response->json());
    }

    /**
     * Call a path under the account (e.g. `/folders`).
     *
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>|null  $body
     *
     * @return array<string, mixed>
     */
    protected function account(NodeContext $context, array $config, string $method, string $path, array $query = [], ?array $body = null): array
    {
        return $this->mail($context, $config, $method, 'accounts/'.$this->accountId($context, $config).$path, $query, $body);
    }

    /**
     * The account the node works in: the connection's `account_id`, else the first the login sees.
     *
     * @param  array<string, mixed>  $config
     *
     * @throws RuntimeException
     */
    protected function accountId(NodeContext $context, array $config): string
    {
        $set = trim(Cast::string($this->accountData($context, $config)['account_id'] ?? ''));

        if ($set !== '') {
            return preg_match('/^\d+$/', $set) === 1 ? $set : throw new InvalidArgumentException('The Zoho Mail account id in the connection must be a number.');
        }

        $first = Cast::array(data_get($this->mail($context, $config, 'GET', 'accounts'), 'data.0'));

        return isset($first['accountId']) ? Cast::string($first['accountId']) : throw new RuntimeException('Zoho Mail did not show an account for this login.');
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>|null  $body
     */
    protected function mailRaw(NodeContext $context, array $config, string $method, string $path, array $query = [], ?array $body = null): Response
    {
        $login = resolve(CrmAccessTokens::class)->zohoApp($this->accountData($context, $config), 'mail');
        $options = ['query' => array_filter($query, fn (mixed $value): bool => $value !== null)];

        if ($body !== null) {
            $options['json'] = $body === [] ? new stdClass : $body;
        }

        return Http::withHeaders(['Authorization' => 'Zoho-oauthtoken '.$login['token']])->acceptJson()->timeout(30)->send(strtoupper($method), $login['base'].'/'.$path, $options);
    }

    /**
     * @throws RuntimeException
     */
    protected function assertOk(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        $message = Cast::string($response->json('data.errorCode') ?? $response->json('status.description') ?? $response->json('data.moreInfo') ?? "HTTP {$response->status()}");
        $hint = match (true) {
            $response->status() === 401 => ' Reconnect Zoho Mail: the token was refused or lacks the Mail scopes.',
            $response->status() === 403 => ' The Zoho Mail user is not allowed to do that.',
            $response->status() === 429 => ' Zoho Mail is rate limiting the account; try again in a moment.',
            default => '',
        };

        throw new RuntimeException('Zoho Mail error: '.mb_substr($message, 0, 400).(str_ends_with($message, '.') ? '' : '.').$hint);
    }

    /**
     * Read a list page by page until `$limit` records are in.
     *
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $query
     *
     * @return list<array<string, mixed>>
     */
    protected function listAll(NodeContext $context, array $config, string $path, array $query, int $limit): array
    {
        $records = [];
        $account = $this->accountId($context, $config);

        do {
            $want = min(200, $limit - count($records));
            $rows = array_values(array_filter((array) ($this->mail($context, $config, 'GET', "accounts/{$account}{$path}", [...$query, 'start' => count($records) + 1, 'limit' => $want])['data'] ?? []), is_array(...)));
            array_push($records, ...$rows);
        } while (count($rows) === $want && count($records) < $limit);

        return Cast::rows(array_slice($records, 0, $limit));
    }

    /**
     * A message or folder id (a long number) from a setting, checked so it can sit in a URL.
     *
     * @param  array<string, mixed>  $config
     *
     * @throws InvalidArgumentException
     */
    protected function numericId(array $config, string $key, string $label): string
    {
        $value = trim(Cast::string($config[$key] ?? ''));

        if ($value === '') {
            throw new InvalidArgumentException("{$label} is required.");
        }

        return preg_match('/^\d{6,25}$/', $value) === 1 ? $value : throw new InvalidArgumentException("{$label} must be a Zoho Mail id (a long number).");
    }

    /**
     * @param  array<string, mixed>  $config
     *
     * @throws InvalidArgumentException
     */
    protected function optionalId(array $config, string $key, string $label): ?string
    {
        return filled($config[$key] ?? null) ? $this->numericId($config, $key, $label) : null;
    }

    /**
     * @param  array<string, mixed>  $config
     *
     * @throws InvalidArgumentException
     */
    protected function requiredString(array $config, string $key, string $label): string
    {
        $value = trim(Cast::string($config[$key] ?? ''));

        return $value !== '' ? $value : throw new InvalidArgumentException("{$label} is required.");
    }

    /**
     * Checked email addresses from a list or a comma separated setting.
     *
     * @param  array<string, mixed>  $config
     *
     * @return list<string>
     *
     * @throws InvalidArgumentException
     */
    protected function addresses(array $config, string $key, bool $required = false): array
    {
        $value = $config[$key] ?? null;
        $found = [];

        foreach (is_array($value) ? $value : (preg_split('/[\s,;]+/', Cast::string($value), -1, PREG_SPLIT_NO_EMPTY) ?: []) as $address) {
            $address = strtolower(trim(Cast::string($address)));

            if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
                throw new InvalidArgumentException("\"{$address}\" is not an email address.");
            }

            $found[] = $address;
        }

        if ($required && $found === []) {
            throw new InvalidArgumentException('At least one email address is needed.');
        }

        return $found;
    }

    /**
     * How many records a list node reads: its `limit`, between 1 and `$max`.
     *
     * @param  array<string, mixed>  $config
     */
    protected function limit(array $config, int $default, int $max = 1000): int
    {
        return max(1, min($max, Cast::int($config['limit'] ?? $default)));
    }

    /**
     * @param  array<string, mixed>  $message
     *
     * @return array<string, mixed>
     */
    protected function shapeMessage(array $message): array
    {
        $received = $message['receivedTime'] ?? null;

        return ['id' => isset($message['messageId']) ? Cast::string($message['messageId']) : null, 'folder_id' => isset($message['folderId']) ? Cast::string($message['folderId']) : null, 'subject' => $message['subject'] ?? null, 'from' => $message['fromAddress'] ?? $message['sender'] ?? null, 'from_name' => $message['sender'] ?? null, 'to' => $message['toAddress'] ?? null, 'summary' => $message['summary'] ?? null, 'unread' => ($message['status'] ?? null) !== null ? Cast::string($message['status']) === '0' : null, 'has_attachment' => ($message['hasAttachment'] ?? '0') === '1' || ($message['hasAttachment'] ?? false) === true, 'received_at' => is_numeric($received) ? gmdate('c', intdiv(Cast::int($received), 1000)) : null];
    }

    /**
     * @return array<string, mixed>
     */
    protected function folderField(string $title = 'Folder'): array
    {
        return Field::dynamic($title, 'zoho_mail.folders', null, 'Inbox');
    }
}
