<?php

declare(strict_types=1);

use App\Data\Integrations\NodeContext;
use App\Jobs\Triggers\FireTriggerEventJob;
use App\Jobs\Triggers\PollTriggerJob;
use App\Jobs\Triggers\SyncTriggerSubscriptionJob;
use App\Models\Auth\User;
use App\Models\Triggers\Trigger;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Apps\ZohoMail\Nodes\AbstractZohoMailNode;
use App\Services\Integrations\Apps\ZohoMail\Nodes\ZohoMailGetMessageNode;
use App\Services\Integrations\Apps\ZohoMail\Nodes\ZohoMailListFoldersNode;
use App\Services\Integrations\Apps\ZohoMail\Nodes\ZohoMailListMessagesNode;
use App\Services\Integrations\Apps\ZohoMail\Nodes\ZohoMailMarkReadNode;
use App\Services\Integrations\Apps\ZohoMail\Nodes\ZohoMailMoveMessageNode;
use App\Services\Integrations\Apps\ZohoMail\Nodes\ZohoMailSearchMessagesNode;
use App\Services\Integrations\Apps\ZohoMail\Nodes\ZohoMailSendEmailNode;
use App\Services\Integrations\Apps\ZohoMail\ZohoMailOptions;
use App\Services\Integrations\Options\NodeOptionsQuery;
use App\Services\Integrations\Registry\AsNode;
use App\Services\Integrations\Registry\NodeRegistry;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

const ZMAIL_ACCOUNT = '8000001';
const ZMAIL_FOLDER = '9000000001';
const ZMAIL_MESSAGE = '1700000000000001';

/**
 * @param  array<string, mixed>  $data
 *
 * @return array<string, mixed>
 */
function zmailData(array $data = []): array
{
    return ['region' => 'us', 'client_id' => 'cid', 'api_key' => 'csecret', 'refresh_token' => 'rtoken', ...$data];
}

/**
 * @param  array<string, mixed>  $data
 */
function zmailRun(array $data = []): NodeContext
{
    return appContext('zoho_mail', zmailData($data));
}

/**
 * Answer Zoho Mail and the Zoho login. A key is "METHOD /path" under /api; the
 * account is found by GET /accounts unless the connection names it.
 *
 * @param  array<string, mixed>  $routes
 */
function fakeZohoMail(array $routes): void
{
    $routes = ['GET /accounts' => ['data' => [['accountId' => ZMAIL_ACCOUNT, 'primaryEmailAddress' => 'me@acme.com']]], ...$routes];

    Http::swap(new Factory);
    Http::fake(['*zoho*' => function (Request $request) use ($routes) {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);

        if ($path === '/oauth/v2/token') {
            return Http::response(['access_token' => '1000.zoho-session', 'api_domain' => 'https://www.zohoapis.com', 'token_type' => 'Bearer', 'expires_in' => 3600]);
        }

        $key = $request->method().' '.preg_replace('~^/api~', '', $path);
        $route = array_key_exists($key, $routes) ? $key : collect(array_keys($routes))->first(fn (string $pattern): bool => Str::is($pattern, $key));

        if ($route === null) {
            return Http::response(['status' => ['code' => 404], 'data' => ['errorCode' => "Nothing fakes {$key}"]], 404);
        }

        $answer = value($routes[$route], $request);

        return $answer instanceof PromiseInterface ? $answer : Http::response($answer);
    }]);
}

function zmailRequest(string $route): Request
{
    $found = array_values(array_filter(Http::recorded()->all(), fn (array $pair): bool => $pair[0]->method().' '.preg_replace('~^/api~', '', (string) parse_url($pair[0]->url(), PHP_URL_PATH)) === $route));

    expect($found)->toHaveCount(1);

    return $found[0][0];
}

/**
 * @return array<string, mixed>
 */
function zmailBody(string $route): array
{
    return (array) json_decode(zmailRequest($route)->body(), true);
}

/**
 * @return array<string, string>
 */
function zmailQuery(string $route): array
{
    parse_str((string) parse_url(zmailRequest($route)->url(), PHP_URL_QUERY), $query);

    return $query;
}

/**
 * @return array<string, mixed>
 */
function zmailMessage(string $id = ZMAIL_MESSAGE): array
{
    return ['messageId' => $id, 'folderId' => ZMAIL_FOLDER, 'subject' => 'Hello', 'sender' => 'Ada', 'fromAddress' => 'ada@example.com', 'toAddress' => 'me@acme.com', 'summary' => 'Hi there', 'status' => '0', 'hasAttachment' => '0', 'receivedTime' => '1772000000000'];
}

describe('zoho mail nodes', function (): void {
    it('registers the nodes under the zoho_mail connector', function (): void {
        $registry = resolve(NodeRegistry::class);
        $types = array_filter(array_column($registry->descriptors(), 'type'), fn (string $type): bool => str_starts_with($type, 'zoho_mail_'));

        expect(count($types))->toBeGreaterThanOrEqual(9);

        foreach ($types as $type) {
            expect($registry->resolve($type))->toBeInstanceOf(AbstractZohoMailNode::class)->and(AsNode::of($registry->resolve($type)::class)?->category)->toBe('zoho_mail');
        }
    });

    it('lists messages of a folder in the first account, newest first, with the token in a header', function (): void {
        fakeZohoMail(['GET /accounts/'.ZMAIL_ACCOUNT.'/messages/view' => ['data' => [zmailMessage()]]]);

        $output = (new ZohoMailListMessagesNode)->execute(zmailRun(), ['folder_id' => ZMAIL_FOLDER, 'unread_only' => true]);

        $request = zmailRequest('GET /accounts/'.ZMAIL_ACCOUNT.'/messages/view');

        expect($output['messages'][0])->toMatchArray(['id' => ZMAIL_MESSAGE, 'subject' => 'Hello', 'from' => 'ada@example.com', 'unread' => true, 'received_at' => gmdate('c', 1772000000)])
            ->and($request->url())->toStartWith('https://mail.zoho.com/api/accounts/')
            ->and($request->header('Authorization')[0])->toBe('Zoho-oauthtoken 1000.zoho-session')
            ->and(zmailQuery('GET /accounts/'.ZMAIL_ACCOUNT.'/messages/view'))->toMatchArray(['folderId' => ZMAIL_FOLDER, 'status' => 'unread', 'start' => '1']);
    });

    it('uses the account id of the connection without asking for the accounts', function (): void {
        fakeZohoMail(['GET /accounts/555/messages/view' => ['data' => []]]);

        (new ZohoMailListMessagesNode)->execute(zmailRun(['account_id' => '555']), []);

        Http::assertNotSent(fn (Request $request): bool => parse_url($request->url(), PHP_URL_PATH) === '/api/accounts');
    });

    it('searches by joining the terms and needs at least one', function (): void {
        fakeZohoMail(['GET /accounts/'.ZMAIL_ACCOUNT.'/messages/search' => ['data' => [zmailMessage()]]]);

        (new ZohoMailSearchMessagesNode)->execute(zmailRun(), ['from' => 'ada@example.com', 'subject' => 'Hello']);

        expect(zmailQuery('GET /accounts/'.ZMAIL_ACCOUNT.'/messages/search')['searchKey'])->toBe('from:ada@example.com::subject:Hello')
            ->and(fn () => (new ZohoMailSearchMessagesNode)->execute(zmailRun(), []))->toThrow(InvalidArgumentException::class);
    });

    it('says a missing message is not found, and returns the content of one that is', function (): void {
        $path = 'GET /accounts/'.ZMAIL_ACCOUNT.'/folders/'.ZMAIL_FOLDER.'/messages/'.ZMAIL_MESSAGE.'/content';
        fakeZohoMail([$path => fn () => Http::response(['data' => ['errorCode' => 'INVALID_MESSAGE']], 404)]);
        $missing = (new ZohoMailGetMessageNode)->execute(zmailRun(), ['folder_id' => ZMAIL_FOLDER, 'message_id' => ZMAIL_MESSAGE]);

        fakeZohoMail([$path => ['data' => ['content' => '<p>Hi</p>']]]);
        $found = (new ZohoMailGetMessageNode)->execute(zmailRun(), ['folder_id' => ZMAIL_FOLDER, 'message_id' => ZMAIL_MESSAGE]);

        expect($missing)->toBe(['found' => false, 'id' => ZMAIL_MESSAGE])->and($found['content'])->toBe('<p>Hi</p>');
    });

    it('sends from the main address, with checked recipients', function (): void {
        fakeZohoMail(['POST /accounts/'.ZMAIL_ACCOUNT.'/messages' => ['data' => ['messageId' => '77']]]);

        $output = (new ZohoMailSendEmailNode)->execute(zmailRun(), ['to' => 'Ada@Example.com, bob@example.com', 'subject' => 'Hi', 'content' => 'Hello', 'cc' => 'cc@example.com']);

        expect($output)->toMatchArray(['sent' => true, 'from' => 'me@acme.com', 'to' => ['ada@example.com', 'bob@example.com'], 'id' => '77'])
            ->and(zmailBody('POST /accounts/'.ZMAIL_ACCOUNT.'/messages'))->toMatchArray(['fromAddress' => 'me@acme.com', 'toAddress' => 'ada@example.com,bob@example.com', 'ccAddress' => 'cc@example.com', 'mailFormat' => 'plaintext'])
            ->and(fn () => (new ZohoMailSendEmailNode)->execute(zmailRun(), ['to' => 'nope', 'subject' => 'x', 'content' => 'y']))->toThrow(InvalidArgumentException::class);
    });

    it('marks a message read or unread and moves it', function (): void {
        fakeZohoMail(['PUT /accounts/'.ZMAIL_ACCOUNT.'/updatemessage' => ['data' => []]]);

        (new ZohoMailMarkReadNode)->execute(zmailRun(), ['folder_id' => ZMAIL_FOLDER, 'message_id' => ZMAIL_MESSAGE]);
        expect(zmailBody('PUT /accounts/'.ZMAIL_ACCOUNT.'/updatemessage'))->toBe(['mode' => 'markAsRead', 'messageId' => [ZMAIL_MESSAGE], 'folderId' => ZMAIL_FOLDER]);

        fakeZohoMail(['PUT /accounts/'.ZMAIL_ACCOUNT.'/updatemessage' => ['data' => []]]);
        $moved = (new ZohoMailMoveMessageNode)->execute(zmailRun(), ['folder_id' => ZMAIL_FOLDER, 'message_id' => ZMAIL_MESSAGE, 'destination_id' => '9000000002']);

        expect($moved)->toBe(['moved' => true, 'id' => ZMAIL_MESSAGE, 'folder_id' => '9000000002'])
            ->and(zmailBody('PUT /accounts/'.ZMAIL_ACCOUNT.'/updatemessage'))->toMatchArray(['mode' => 'moveMessage', 'destfolderId' => '9000000002']);
    });

    it('explains an error with a hint', function (): void {
        fakeZohoMail(['GET /accounts/'.ZMAIL_ACCOUNT.'/folders' => fn () => Http::response(['data' => ['errorCode' => 'INVALID_OAUTHTOKEN']], 401)]);

        expect(fn () => (new ZohoMailListFoldersNode)->execute(zmailRun(), []))->toThrow(RuntimeException::class, 'Reconnect Zoho Mail');
    });
});

describe('zoho mail options', function (): void {
    it('lists the folders of the first account, filtered by the search', function (): void {
        fakeZohoMail(['GET /accounts/'.ZMAIL_ACCOUNT.'/folders' => ['data' => [['folderId' => ZMAIL_FOLDER, 'folderName' => 'Inbox'], ['folderId' => '9000000002', 'folderName' => 'Sent']]]]);
        $workspace = Workspace::factory()->create();

        $page = resolve(ZohoMailOptions::class)->load('zoho_mail.folders', new NodeOptionsQuery($workspace, User::factory()->create(), [], 'csecret', 'inb', credentialData: zmailData()));

        expect($page->toArray()['options'])->toBe([['value' => ZMAIL_FOLDER, 'label' => 'Inbox']]);
    });
});

describe('zoho mail trigger', function (): void {
    it('polls new mail: a baseline first, then one run for each new message', function (): void {
        Queue::fake([FireTriggerEventJob::class, PollTriggerJob::class]);
        fakeZohoMail([]);
        $workspace = Workspace::factory()->create();
        $owner = $workspace->owner;
        $workflow = appWorkflow($workspace);
        $credential = connectAccount('zoho_mail', zmailData(), $workspace);
        publishAppGraph($workflow, [
            'nodes' => [
                ['key' => 'start', 'type' => 'zoho_mail_list_new_messages', 'config' => ['credential_id' => $credential->id, 'activate' => true]],
                ['key' => 'next', 'type' => 'transform', 'config' => ['mapping' => []]],
            ],
            'edges' => [['from' => 'start', 'to' => 'next']],
        ]);
        $trigger = Trigger::query()->where('target_id', $workflow->id)->where('trigger_node_key', 'start')->firstOrFail();
        SyncTriggerSubscriptionJob::dispatchSync($trigger->id);
        $poll = fn (array $ids) => fakeZohoMail(['GET /accounts/'.ZMAIL_ACCOUNT.'/messages/view' => ['data' => array_map(fn (string $id): array => zmailMessage($id), $ids)]]);

        $poll(['1700000000000001']);
        pollNow(new PollTriggerJob($trigger->fresh()));
        expect($trigger->events()->where('status', 'queued')->count())->toBe(0);

        $poll(['1700000000000003', '1700000000000002', '1700000000000001']);
        pollNow(new PollTriggerJob($trigger->fresh()));

        expect($trigger->events()->where('status', 'queued')->get()->pluck('payload.id')->sort()->values()->all())->toBe(['1700000000000002', '1700000000000003']);
    });
});
