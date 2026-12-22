<?php

declare(strict_types=1);

use App\Data\Integrations\NodeContext;
use App\Jobs\Triggers\FireTriggerEventJob;
use App\Jobs\Triggers\PollTriggerJob;
use App\Jobs\Triggers\SyncTriggerSubscriptionJob;
use App\Models\Auth\User;
use App\Models\Triggers\Trigger;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Apps\ZohoCliq\Nodes\AbstractZohoCliqNode;
use App\Services\Integrations\Apps\ZohoCliq\Nodes\ZohoCliqListChannelsNode;
use App\Services\Integrations\Apps\ZohoCliq\Nodes\ZohoCliqListMessagesNode;
use App\Services\Integrations\Apps\ZohoCliq\Nodes\ZohoCliqSendChannelMessageNode;
use App\Services\Integrations\Apps\ZohoCliq\Nodes\ZohoCliqSendChatMessageNode;
use App\Services\Integrations\Apps\ZohoCliq\Nodes\ZohoCliqSendDirectMessageNode;
use App\Services\Integrations\Apps\ZohoCliq\ZohoCliqOptions;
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

/**
 * @return array<string, mixed>
 */
function zcliqData(): array
{
    return ['region' => 'us', 'client_id' => 'cid', 'api_key' => 'csecret', 'refresh_token' => 'rtoken'];
}

function zcliqRun(): NodeContext
{
    return appContext('zoho_cliq', zcliqData());
}

/**
 * Answer Zoho Cliq and the Zoho login. A key is "METHOD /path" under /api/v2.
 *
 * @param  array<string, mixed>  $routes
 */
function fakeZohoCliq(array $routes): void
{
    Http::swap(new Factory);
    Http::fake(['*zoho*' => function (Request $request) use ($routes) {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);

        if ($path === '/oauth/v2/token') {
            return Http::response(['access_token' => '1000.zoho-session', 'api_domain' => 'https://www.zohoapis.com', 'token_type' => 'Bearer', 'expires_in' => 3600]);
        }

        $key = $request->method().' '.preg_replace('~^/api/v2~', '', rawurldecode($path));
        $route = array_key_exists($key, $routes) ? $key : collect(array_keys($routes))->first(fn (string $pattern): bool => Str::is($pattern, $key));

        if ($route === null) {
            return Http::response(['message' => "Nothing fakes {$key}"], 404);
        }

        $answer = value($routes[$route], $request);

        return $answer instanceof PromiseInterface ? $answer : Http::response($answer);
    }]);
}

function zcliqRequest(string $route): Request
{
    $found = array_values(array_filter(Http::recorded()->all(), fn (array $pair): bool => $pair[0]->method().' '.preg_replace('~^/api/v2~', '', rawurldecode((string) parse_url($pair[0]->url(), PHP_URL_PATH))) === $route));

    expect($found)->toHaveCount(1);

    return $found[0][0];
}

/**
 * @return array<string, mixed>
 */
function zcliqBody(string $route): array
{
    return (array) json_decode(zcliqRequest($route)->body(), true);
}

describe('zoho cliq nodes', function (): void {
    it('registers the nodes under the zoho_cliq connector', function (): void {
        $registry = resolve(NodeRegistry::class);
        $types = array_filter(array_column($registry->descriptors(), 'type'), fn (string $type): bool => str_starts_with($type, 'zoho_cliq_'));

        expect(count($types))->toBeGreaterThanOrEqual(6);

        foreach ($types as $type) {
            expect($registry->resolve($type))->toBeInstanceOf(AbstractZohoCliqNode::class)->and(AsNode::of($registry->resolve($type)::class)?->category)->toBe('zoho_cliq');
        }
    });

    it('lists channels with the token in a header', function (): void {
        fakeZohoCliq(['GET /channels' => ['channels' => [['channel_id' => 'C1', 'name' => 'General', 'unique_name' => 'general', 'chat_id' => 'CT_1']]]]);

        $output = (new ZohoCliqListChannelsNode)->execute(zcliqRun(), []);

        $request = zcliqRequest('GET /channels');

        expect($output['channels'][0])->toMatchArray(['unique_name' => 'general', 'chat_id' => 'CT_1'])
            ->and($request->url())->toStartWith('https://cliq.zoho.com/api/v2/channels')
            ->and($request->header('Authorization')[0])->toBe('Zoho-oauthtoken 1000.zoho-session');
    });

    it('posts to a channel by its unique name, optionally as a bot, and refuses a bad name', function (): void {
        fakeZohoCliq(['POST /channelsbyname/general/message' => ['message_id' => 'M1']]);

        $output = (new ZohoCliqSendChannelMessageNode)->execute(zcliqRun(), ['channel' => 'General', 'text' => 'Deploy done', 'bot' => 'deploybot']);

        expect($output)->toBe(['sent' => true, 'channel' => 'general', 'id' => 'M1'])
            ->and(zcliqBody('POST /channelsbyname/general/message'))->toBe(['text' => 'Deploy done'])
            ->and(zcliqRequest('POST /channelsbyname/general/message')->url())->toContain('bot_unique_name=deploybot')
            ->and(fn (): array => (new ZohoCliqSendChannelMessageNode)->execute(zcliqRun(), ['channel' => '../x', 'text' => 'y']))->toThrow(InvalidArgumentException::class);
    });

    it('messages a person by email and a chat by id', function (): void {
        fakeZohoCliq(['POST /buddies/ada@acme.com/message' => ['message_id' => 'M2'], 'POST /chats/CT_9/message' => ['message_id' => 'M3']]);

        $dm = (new ZohoCliqSendDirectMessageNode)->execute(zcliqRun(), ['email' => 'Ada@Acme.com', 'text' => 'Hi']);
        $chat = (new ZohoCliqSendChatMessageNode)->execute(zcliqRun(), ['chat_id' => 'CT_9', 'text' => 'Hi all']);

        expect($dm['id'])->toBe('M2')->and($chat['id'])->toBe('M3')
            ->and(fn (): array => (new ZohoCliqSendDirectMessageNode)->execute(zcliqRun(), ['email' => 'nope', 'text' => 'x']))->toThrow(InvalidArgumentException::class);
    });

    it('reads a channel through its chat, newest first', function (): void {
        fakeZohoCliq(['GET /channelsbyname/general' => ['chat_id' => 'CT_1'], 'GET /chats/CT_1/messages' => ['data' => [['id' => 'a', 'time' => 1772000000000, 'text' => 'old', 'sender' => ['id' => '1', 'name' => 'Ada']], ['id' => 'b', 'time' => 1772000100000, 'text' => 'new', 'sender' => ['id' => '2', 'name' => 'Bob']]]]]);

        $output = (new ZohoCliqListMessagesNode)->execute(zcliqRun(), ['channel' => 'general']);

        expect(array_column($output['messages'], 'id'))->toBe(['b', 'a'])->and($output['messages'][0])->toMatchArray(['text' => 'new', 'sender' => 'Bob', 'sent_at' => gmdate('c', 1772000100)]);
    });

    it('explains an error with a hint', function (): void {
        fakeZohoCliq(['GET /channels' => fn () => Http::response(['message' => 'oauth_token_invalid'], 401)]);

        expect(fn (): array => (new ZohoCliqListChannelsNode)->execute(zcliqRun(), []))->toThrow(RuntimeException::class, 'Reconnect Zoho Cliq');
    });
});

describe('zoho cliq options', function (): void {
    it('lists channels by unique name, filtered by the search', function (): void {
        fakeZohoCliq(['GET /channels' => ['channels' => [['name' => 'General', 'unique_name' => 'general'], ['name' => 'Ops', 'unique_name' => 'ops', 'description' => 'On call']]]]);
        $workspace = Workspace::factory()->create();

        $page = resolve(ZohoCliqOptions::class)->load('zoho_cliq.channels', new NodeOptionsQuery($workspace, User::factory()->create(), [], 'csecret', 'ops', credentialData: zcliqData()));

        expect($page->toArray()['options'])->toBe([['value' => 'ops', 'label' => 'Ops', 'description' => 'On call']]);
    });
});

describe('zoho cliq trigger', function (): void {
    it('polls messages: a baseline first, then one run for each new one', function (): void {
        Queue::fake([FireTriggerEventJob::class, PollTriggerJob::class]);
        fakeZohoCliq([]);
        $workspace = Workspace::factory()->create();
        $owner = $workspace->owner;
        $workflow = appWorkflow($workspace);
        $credential = connectAccount('zoho_cliq', zcliqData(), $workspace);
        publishAppGraph($workflow, [
            'nodes' => [
                ['key' => 'start', 'type' => 'zoho_cliq_list_messages', 'config' => ['credential_id' => $credential->id, 'chat_id' => 'CT_1', 'activate' => true]],
                ['key' => 'next', 'type' => 'transform', 'config' => ['mapping' => []]],
            ],
            'edges' => [['from' => 'start', 'to' => 'next']],
        ]);
        $trigger = Trigger::query()->where('target_id', $workflow->id)->where('trigger_node_key', 'start')->firstOrFail();
        dispatch_sync(new SyncTriggerSubscriptionJob($trigger->id));
        $poll = fn (array $ids) => fakeZohoCliq(['GET /chats/CT_1/messages' => ['data' => array_map(fn (string $id, int $n): array => ['id' => $id, 'time' => 1772000000000 + $n, 'text' => $id], $ids, array_keys($ids))]]);

        $poll(['m1']);
        pollNow(new PollTriggerJob($trigger->fresh()));
        expect($trigger->events()->where('status', 'queued')->count())->toBe(0);

        $poll(['m3', 'm2', 'm1']);
        pollNow(new PollTriggerJob($trigger->fresh()));

        expect($trigger->events()->where('status', 'queued')->get()->pluck('payload.id')->sort()->values()->all())->toBe(['m2', 'm3']);
    });
});
