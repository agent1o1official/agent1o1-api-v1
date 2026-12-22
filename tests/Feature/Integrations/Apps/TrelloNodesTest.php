<?php

declare(strict_types=1);

use App\Data\Integrations\NodeContext;
use App\Enums\Triggers\SubscriptionStatus;
use App\Exceptions\Integrations\ConnectorFailed;
use App\Jobs\Triggers\FireTriggerEventJob;
use App\Jobs\Triggers\PollTriggerJob;
use App\Jobs\Triggers\SyncTriggerSubscriptionJob;
use App\Models\Auth\User;
use App\Models\Triggers\ProviderWatch;
use App\Models\Triggers\Trigger;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Apps\Trello\Nodes\AbstractTrelloNode;
use App\Services\Integrations\Apps\Trello\Nodes\TrelloAddCommentNode;
use App\Services\Integrations\Apps\Trello\Nodes\TrelloAddLabelNode;
use App\Services\Integrations\Apps\Trello\Nodes\TrelloCreateCardNode;
use App\Services\Integrations\Apps\Trello\Nodes\TrelloCreateChecklistNode;
use App\Services\Integrations\Apps\Trello\Nodes\TrelloCreateLabelNode;
use App\Services\Integrations\Apps\Trello\Nodes\TrelloListActivityNode;
use App\Services\Integrations\Apps\Trello\Nodes\TrelloListCardsNode;
use App\Services\Integrations\Apps\Trello\Nodes\TrelloMoveCardNode;
use App\Services\Integrations\Apps\Trello\Nodes\TrelloRemoveLabelNode;
use App\Services\Integrations\Apps\Trello\Nodes\TrelloSearchCardsNode;
use App\Services\Integrations\Apps\Trello\Nodes\TrelloUpdateCardNode;
use App\Services\Integrations\Apps\Trello\Nodes\TrelloUpdateListNode;
use App\Services\Integrations\Apps\Trello\TrelloOptions;
use App\Services\Integrations\Options\NodeOptionsQuery;
use App\Services\Integrations\Registry\AsNode;
use App\Services\Integrations\Registry\NodeRegistry;
use App\Services\Triggers\Push\TrelloSource;
use App\Services\Triggers\Push\WatchManager;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

const TRELLO_BOARD = '5f1c2b3a4d5e6f7a8b9c0d1e';
const TRELLO_LIST = '5f1c2b3a4d5e6f7a8b9c0d2f';
const TRELLO_CARD = '5f1c2b3a4d5e6f7a8b9c0d3a';

/**
 * A run with a connected Trello account in its workspace.
 */
function trelloRun(): NodeContext
{
    return appContext('trello', ['app_key' => 'appkey1', 'api_key' => 'tok1']);
}

/**
 * Answer Trello. A key is "METHOD /path" under /1 (a trailing * takes any id);
 * the value is the JSON body (null is a 200 with nothing), or a closure
 * returning a response. A route nobody answers is a 404, so a node that calls
 * something unexpected fails the test.
 *
 * @param  array<string, mixed>  $routes
 */
function fakeTrello(array $routes): void
{
    Http::swap(new Factory);
    Http::fake(['api.trello.com/*' => function (Request $request) use ($routes) {
        $key = $request->method().' '.preg_replace('~^/1~', '', (string) parse_url($request->url(), PHP_URL_PATH));
        $route = array_key_exists($key, $routes) ? $key : collect(array_keys($routes))->first(fn (string $pattern): bool => Str::is($pattern, $key));

        if ($route === null) {
            return Http::response('The requested resource was not found.', 404);
        }

        $answer = value($routes[$route], $request);

        return $answer instanceof PromiseInterface ? $answer : Http::response($answer ?? []);
    }]);
}

/**
 * The request made to a route.
 */
function trelloRequest(string $route): Request
{
    $found = array_values(array_filter(Http::recorded()->all(), fn (array $pair): bool => $pair[0]->method().' '.preg_replace('~^/1~', '', (string) parse_url($pair[0]->url(), PHP_URL_PATH)) === $route));

    expect($found)->toHaveCount(1);

    return $found[0][0];
}

/**
 * @return array<string, mixed>
 */
function trelloBody(string $route): array
{
    return (array) json_decode(trelloRequest($route)->body(), true);
}

/**
 * @return array<string, string>
 */
function trelloQuery(string $route): array
{
    parse_str((string) parse_url(trelloRequest($route)->url(), PHP_URL_QUERY), $query);

    return $query;
}

/**
 * @param  array<string, mixed>  $extra
 *
 * @return array<string, mixed>
 */
function trelloCard(string $id = TRELLO_CARD, array $extra = []): array
{
    return ['id' => $id, 'name' => 'Write the email', 'desc' => 'Draft it', 'shortUrl' => 'https://trello.com/c/abc', 'idList' => TRELLO_LIST, 'idBoard' => TRELLO_BOARD, 'due' => null, 'dueComplete' => false, 'closed' => false, 'labels' => [['name' => 'Urgent', 'color' => 'red']], 'idLabels' => ['l1'], 'idMembers' => ['m1'], 'dateLastActivity' => '2026-03-01T10:00:00.000Z', ...$extra];
}

describe('trello nodes', function (): void {
    it('registers the nodes under the trello connector', function (): void {
        $registry = resolve(NodeRegistry::class);
        $types = array_filter(array_column($registry->descriptors(), 'type'), fn (string $type): bool => str_starts_with($type, 'trello_'));

        expect(count($types))->toBeGreaterThanOrEqual(29);

        foreach ($types as $type) {
            expect($registry->resolve($type))->toBeInstanceOf(AbstractTrelloNode::class)->and(AsNode::of($registry->resolve($type)::class)?->category)->toBe('trello');
        }
    });

    it('creates a card with the key and token in the query and the card in the body', function (): void {
        fakeTrello(['POST /cards' => trelloCard()]);

        $output = (new TrelloCreateCardNode)->execute(trelloRun(), ['list_id' => TRELLO_LIST, 'name' => ' Write the email ', 'description' => 'Draft it', 'due' => '2026-03-05T09:00:00Z', 'label_ids' => ['abc123', 'def456'], 'member_ids' => 'm1, m2', 'position' => 'top']);

        expect($output)->toMatchArray(['id' => TRELLO_CARD, 'name' => 'Write the email', 'url' => 'https://trello.com/c/abc', 'list_id' => TRELLO_LIST, 'labels' => ['Urgent'], 'archived' => false])
            ->and(trelloBody('POST /cards'))->toBe(['idList' => TRELLO_LIST, 'name' => 'Write the email', 'desc' => 'Draft it', 'due' => '2026-03-05T09:00:00.000Z', 'idLabels' => 'abc123,def456', 'idMembers' => 'm1,m2', 'pos' => 'top'])
            ->and(trelloQuery('POST /cards'))->toMatchArray(['key' => 'appkey1', 'token' => 'tok1']);
    });

    it('checks ids and links before calling Trello', function (): void {
        $node = new TrelloCreateCardNode;
        $run = trelloRun();

        expect(fn (): array => $node->execute($run, ['list_id' => '../boards', 'name' => 'x']))->toThrow(InvalidArgumentException::class, 'not a valid Trello id')
            ->and(fn (): array => $node->execute($run, ['name' => 'x']))->toThrow(InvalidArgumentException::class, 'The list is required')
            ->and(fn (): array => $node->execute($run, ['list_id' => TRELLO_LIST, 'name' => 'x', 'url_source' => 'javascript:alert(1)']))->toThrow(InvalidArgumentException::class, 'must start with http')
            ->and(fn (): array => $node->execute($run, ['list_id' => TRELLO_LIST, 'name' => 'x', 'label_ids' => ['ok', 'bad/id']]))->toThrow(InvalidArgumentException::class, 'not a valid Trello id')
            ->and(fn (): array => $node->execute(new NodeContext(Workspace::factory()->create()->id), ['list_id' => TRELLO_LIST, 'name' => 'x']))->toThrow(ConnectorFailed::class);
        Http::assertNothingSent();
    });

    it('updates only what is filled in, and moves a card', function (): void {
        fakeTrello(['PUT /cards/'.TRELLO_CARD => trelloCard(extra: ['closed' => true])]);
        $run = trelloRun();

        $output = (new TrelloUpdateCardNode)->execute($run, ['card_id' => TRELLO_CARD, 'due_complete' => 'done', 'archived' => 'yes']);
        expect($output['archived'])->toBeTrue()->and(trelloBody('PUT /cards/'.TRELLO_CARD))->toBe(['dueComplete' => true, 'closed' => true])
            ->and(fn (): array => (new TrelloUpdateCardNode)->execute($run, ['card_id' => TRELLO_CARD]))->toThrow(InvalidArgumentException::class, 'Change at least one thing');

        fakeTrello(['PUT /cards/'.TRELLO_CARD => trelloCard()]);
        (new TrelloMoveCardNode)->execute($run, ['card_id' => TRELLO_CARD, 'list_id' => TRELLO_LIST, 'board_id' => TRELLO_BOARD, 'position' => 'bottom']);

        expect(trelloBody('PUT /cards/'.TRELLO_CARD))->toBe(['idList' => TRELLO_LIST, 'idBoard' => TRELLO_BOARD, 'pos' => 'bottom']);
    });

    it('lists the cards of a list or board and searches', function (): void {
        fakeTrello(['GET /lists/'.TRELLO_LIST.'/cards' => [trelloCard(), trelloCard('5f1c2b3a4d5e6f7a8b9c0d3b')], 'GET /search' => ['cards' => [trelloCard()]]]);
        $run = trelloRun();

        $listed = (new TrelloListCardsNode)->execute($run, ['list_id' => TRELLO_LIST, 'limit' => 1]);
        $found = (new TrelloSearchCardsNode)->execute($run, ['query' => 'launch', 'board_ids' => [TRELLO_BOARD]]);

        expect($listed['count'])->toBe(1)
            ->and($found['cards'][0]['id'])->toBe(TRELLO_CARD)
            ->and(trelloQuery('GET /search'))->toMatchArray(['query' => 'launch', 'modelTypes' => 'cards', 'idBoards' => TRELLO_BOARD])
            ->and(fn (): array => (new TrelloListCardsNode)->execute($run, []))->toThrow(InvalidArgumentException::class, 'The board or the list is required');
    });

    it('comments, adds and removes labels', function (): void {
        fakeTrello([
            'POST /cards/'.TRELLO_CARD.'/actions/comments' => ['id' => 'a1', 'date' => '2026-03-01T10:00:00.000Z', 'data' => ['text' => 'Looks good']],
            'POST /cards/'.TRELLO_CARD.'/idLabels' => [], 'DELETE /cards/'.TRELLO_CARD.'/idLabels/abc123' => [],
        ]);
        $run = trelloRun();

        $comment = (new TrelloAddCommentNode)->execute($run, ['card_id' => TRELLO_CARD, 'text' => 'Looks good']);
        $added = (new TrelloAddLabelNode)->execute($run, ['card_id' => TRELLO_CARD, 'label_id' => 'abc123']);
        $removed = (new TrelloRemoveLabelNode)->execute($run, ['card_id' => TRELLO_CARD, 'label_id' => 'abc123']);

        expect($comment)->toBe(['id' => 'a1', 'card_id' => TRELLO_CARD, 'text' => 'Looks good', 'date' => '2026-03-01T10:00:00.000Z'])
            ->and($added['added'])->toBeTrue()->and($removed['removed'])->toBeTrue()
            ->and(trelloBody('POST /cards/'.TRELLO_CARD.'/idLabels'))->toBe(['value' => 'abc123']);
    });

    it('adds a checklist with its first items', function (): void {
        fakeTrello(['POST /checklists' => ['id' => 'chk1', 'name' => 'Launch'], 'POST /checklists/chk1/checkItems' => ['id' => 'i1']]);

        $output = (new TrelloCreateChecklistNode)->execute(trelloRun(), ['card_id' => TRELLO_CARD, 'name' => 'Launch', 'items' => ['Write', ' ', 'Send']]);

        expect($output)->toBe(['id' => 'chk1', 'name' => 'Launch', 'card_id' => TRELLO_CARD, 'items_added' => 2]);
        Http::assertSentCount(3);
    });

    it('validates a label colour, and renames or archives a list', function (): void {
        fakeTrello(['POST /labels' => ['id' => 'l9', 'name' => 'Urgent', 'color' => 'red'], 'PUT /lists/'.TRELLO_LIST => ['id' => TRELLO_LIST, 'name' => 'Done', 'closed' => true]]);
        $run = trelloRun();

        expect((new TrelloCreateLabelNode)->execute($run, ['board_id' => TRELLO_BOARD, 'name' => 'Urgent', 'color' => 'red']))->toBe(['id' => 'l9', 'name' => 'Urgent', 'color' => 'red'])
            ->and(fn (): array => (new TrelloCreateLabelNode)->execute($run, ['board_id' => TRELLO_BOARD, 'name' => 'x', 'color' => 'teal']))->toThrow(InvalidArgumentException::class, 'not a Trello label colour')
            ->and((new TrelloUpdateListNode)->execute($run, ['list_id' => TRELLO_LIST, 'name' => 'Done', 'archived' => 'yes']))->toBe(['id' => TRELLO_LIST, 'name' => 'Done', 'archived' => true])
            ->and(trelloBody('PUT /lists/'.TRELLO_LIST))->toBe(['name' => 'Done', 'closed' => true]);
    });

    it('reads board activity of one kind, newest first, with the card and list names', function (): void {
        fakeTrello(['GET /boards/'.TRELLO_BOARD.'/actions' => [
            ['id' => 'a2', 'type' => 'updateCard', 'date' => '2026-03-01T11:00:00.000Z', 'memberCreator' => ['fullName' => 'Ada', 'username' => 'ada'], 'data' => ['card' => ['id' => TRELLO_CARD, 'name' => 'Write the email'], 'listBefore' => ['name' => 'To do'], 'listAfter' => ['name' => 'Doing'], 'board' => ['id' => TRELLO_BOARD]]],
            ['id' => 'a1', 'type' => 'updateCard', 'date' => '2026-03-01T10:00:00.000Z', 'data' => ['card' => ['id' => TRELLO_CARD, 'name' => 'x'], 'list' => ['name' => 'To do']]],
        ]]);
        $node = new TrelloListActivityNode;

        $output = $node->execute(trelloRun(), ['board_id' => TRELLO_BOARD, 'event' => 'card_moved', 'since' => '2026-03-01T00:00:00Z']);

        expect($output['activity'][0])->toBe(['id' => 'a2', 'type' => 'updateCard', 'date' => '2026-03-01T11:00:00.000Z', 'member' => 'Ada', 'username' => 'ada', 'card_id' => TRELLO_CARD, 'card_name' => 'Write the email', 'board_id' => TRELLO_BOARD, 'list' => 'Doing', 'list_before' => 'To do', 'text' => null])
            ->and(trelloQuery('GET /boards/'.TRELLO_BOARD.'/actions'))->toMatchArray(['filter' => 'updateCard:idList', 'since' => '2026-03-01T00:00:00.000Z'])
            ->and(fn (): array => $node->execute(trelloRun(), ['board_id' => TRELLO_BOARD, 'event' => 'bogus']))->toThrow(InvalidArgumentException::class, 'not a kind of board activity');
    });

    it('keeps only the archivings when asked for archived cards', function (): void {
        fakeTrello(['GET /boards/'.TRELLO_BOARD.'/actions' => [
            ['id' => 'a1', 'type' => 'updateCard', 'data' => ['card' => ['id' => TRELLO_CARD, 'name' => 'x', 'closed' => true]]],
            ['id' => 'a2', 'type' => 'updateCard', 'data' => ['card' => ['id' => TRELLO_CARD, 'name' => 'x', 'closed' => false]]],
        ]]);

        $output = (new TrelloListActivityNode)->execute(trelloRun(), ['board_id' => TRELLO_BOARD, 'event' => 'card_archived']);

        expect(array_column($output['activity'], 'id'))->toBe(['a1']);
    });

    it('says what Trello said when it refuses', function (): void {
        fakeTrello(['POST /cards' => fn () => Http::response('invalid token', 401)]);

        expect(fn (): array => (new TrelloCreateCardNode)->execute(trelloRun(), ['list_id' => TRELLO_LIST, 'name' => 'x']))->toThrow(RuntimeException::class, 'Trello error: invalid token.');
    });
});

describe('trello dropdowns', function (): void {
    it('lists boards, and a board\'s lists and labels, sending the key and token', function (): void {
        fakeTrello([
            'GET /members/me/boards' => [['id' => TRELLO_BOARD, 'name' => 'Marketing']],
            'GET /boards/'.TRELLO_BOARD.'/lists' => [['id' => TRELLO_LIST, 'name' => 'To do']],
            'GET /boards/'.TRELLO_BOARD.'/labels' => [['id' => 'l1', 'name' => 'Urgent', 'color' => 'red'], ['id' => 'l2', 'name' => '', 'color' => 'green']],
        ]);
        $workspace = Workspace::factory()->create();
        $query = fn (array $config = []): NodeOptionsQuery => new NodeOptionsQuery($workspace, User::factory()->create(), $config, 'tok1', credentialData: ['app_key' => 'appkey1']);
        $source = resolve(TrelloOptions::class);

        expect($source->load('trello.boards', $query())->toArray()['options'])->toBe([['value' => TRELLO_BOARD, 'label' => 'Marketing']])
            ->and($source->load('trello.lists', $query(['board_id' => TRELLO_BOARD]))->toArray()['options'])->toBe([['value' => TRELLO_LIST, 'label' => 'To do']])
            ->and($source->load('trello.labels', $query(['board_id' => TRELLO_BOARD]))->toArray()['options'])->toBe([['value' => 'l1', 'label' => 'Urgent', 'description' => 'red'], ['value' => 'l2', 'label' => 'green']])
            ->and($source->load('trello.lists', $query())->toArray()['options'])->toBe([]);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'key=appkey1') && str_contains($request->url(), 'token=tok1'));
    });
});

/**
 * A published workflow whose first step is the board activity reader switched on
 * as a trigger, with its subscription synced against a faked Trello.
 *
 * @param  array<string, mixed>  $nodeConfig
 * @param  array<string, mixed>  $routes
 */
function trelloTrigger(array $nodeConfig = [], array $routes = [], bool $sync = true): Trigger
{
    Queue::fake([FireTriggerEventJob::class, PollTriggerJob::class]);
    fakeTrello($routes);

    $workspace = Workspace::factory()->create();
    $workflow = appWorkflow($workspace);
    $credential = connectAccount('trello', ['app_key' => 'appkey1', 'api_key' => 'tok1'], $workspace);

    publishAppGraph($workflow, [
        'nodes' => [
            ['key' => 'start', 'type' => 'trello_list_activity', 'config' => ['credential_id' => $credential->id, 'activate' => true, 'board_id' => TRELLO_BOARD, ...$nodeConfig]],
            ['key' => 'next', 'type' => 'transform', 'config' => ['mapping' => []]],
        ],
        'edges' => [['from' => 'start', 'to' => 'next']],
    ]);

    $trigger = Trigger::query()->where('target_id', $workflow->id)->where('trigger_node_key', 'start')->firstOrFail();

    if ($sync) {
        dispatch_sync(new SyncTriggerSubscriptionJob($trigger->id));
    }

    return $trigger->fresh();
}

describe('trello triggers', function (): void {
    it('polls board activity: a baseline first, then one run for each new action', function (): void {
        $trigger = trelloTrigger(sync: false);
        $poll = fn (array $ids) => fakeTrello(['GET /boards/'.TRELLO_BOARD.'/actions' => array_map(fn (string $id): array => ['id' => $id, 'type' => 'createCard', 'date' => '2026-03-01T10:00:00.000Z', 'data' => ['card' => ['id' => TRELLO_CARD, 'name' => 'x']]], $ids)]);

        $poll(['a1']);
        pollNow(new PollTriggerJob($trigger));
        expect($trigger->events()->where('status', 'queued')->count())->toBe(0);

        $poll(['a3', 'a2', 'a1']);
        pollNow(new PollTriggerJob($trigger->fresh()));

        expect($trigger->events()->where('status', 'queued')->get()->pluck('payload.id')->sort()->values()->all())->toBe(['a2', 'a3']);
    });
});

describe('trello instant delivery', function (): void {
    it('creates a webhook on the board with a token URL, and starts a poll when it arrives', function (): void {
        $trigger = trelloTrigger(routes: ['POST /webhooks' => ['id' => 'wh1', 'active' => true]]);
        $watch = ProviderWatch::query()->sole();

        expect($watch->resource_key)->toBe(TRELLO_BOARD)
            ->and($watch->external_id)->toBe('wh1')
            ->and($trigger->subscription->status)->toBe(SubscriptionStatus::Active)
            ->and(trelloBody('POST /webhooks'))->toBe(['callbackURL' => url('/api/hooks/apps/trello').'?token='.$watch->secret, 'idModel' => TRELLO_BOARD, 'description' => 'Flows'])
            ->and(trelloQuery('POST /webhooks'))->toMatchArray(['key' => 'appkey1', 'token' => 'tok1']);

        test()->get('/api/hooks/apps/trello?token='.$watch->secret)->assertOk();

        $body = ['action' => ['id' => 'act1', 'type' => 'createCard', 'data' => []], 'model' => ['id' => TRELLO_BOARD]];
        test()->postJson('/api/hooks/apps/trello?token='.$watch->secret, $body)->assertOk();
        test()->postJson('/api/hooks/apps/trello?token='.$watch->secret, $body)->assertOk();

        Queue::assertPushed(PollTriggerJob::class, 1);
    });

    it('does not register for a board that is mapped from an earlier step', function (): void {
        $trigger = trelloTrigger(['board_id' => '{{ trigger.board }}'], ['POST /webhooks' => ['id' => 'wh1']]);

        expect($trigger->subscription)->toBeNull()->and(ProviderWatch::query()->count())->toBe(0);
    });

    it('refuses a wrong or missing token and is closed while the switch is off', function (): void {
        trelloTrigger(routes: ['POST /webhooks' => ['id' => 'wh1']]);
        $watch = ProviderWatch::query()->sole();
        $body = ['action' => ['id' => 'act1', 'type' => 'createCard']];

        test()->postJson('/api/hooks/apps/trello?token=nope', $body)->assertUnauthorized();
        test()->postJson('/api/hooks/apps/trello', $body)->assertUnauthorized();
        config(['triggers.push.trello.enabled' => false]);
        test()->postJson('/api/hooks/apps/trello?token='.$watch->secret, $body)->assertNotFound();

        Queue::assertNotPushed(PollTriggerJob::class);
    });

    it('says so when Trello refuses the webhook, and drops the watch', function (): void {
        $trigger = trelloTrigger(routes: ['POST /webhooks' => fn () => Http::response('callbackURL is not reachable', 400)]);

        expect($trigger->subscription->status)->toBe(SubscriptionStatus::Failed)->and($trigger->subscription->last_error)->toContain('400')->and(ProviderWatch::query()->count())->toBe(0);
    });

    it('makes the webhook again when Trello turned it off or lost it, and removes it with the watch', function (): void {
        trelloTrigger(routes: ['POST /webhooks' => ['id' => 'wh1']]);
        $watch = ProviderWatch::query()->sole();
        $source = resolve(TrelloSource::class);

        fakeTrello(['GET /webhooks/wh1' => ['id' => 'wh1', 'active' => false], 'POST /webhooks' => ['id' => 'wh2'], 'DELETE /webhooks/wh1' => []]);
        resolve(WatchManager::class)->renew($source, $watch->fresh());
        expect($watch->fresh()->external_id)->toBe('wh2');
        Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE' && parse_url($request->url(), PHP_URL_PATH) === '/1/webhooks/wh1');

        fakeTrello(['GET /webhooks/wh2' => ['id' => 'wh2', 'active' => true]]);
        resolve(WatchManager::class)->renew($source, $watch->fresh());
        Http::assertNotSent(fn (Request $request): bool => $request->method() === 'POST');

        fakeTrello(['DELETE /webhooks/wh2' => []]);
        resolve(WatchManager::class)->remove($source, $watch->fresh());
        expect(ProviderWatch::query()->count())->toBe(0);
    });
});
