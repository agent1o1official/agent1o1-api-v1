<?php

declare(strict_types=1);

use App\Jobs\Triggers\FireTriggerEventJob;
use App\Jobs\Triggers\PollTriggerJob;
use App\Models\Auth\User;
use App\Models\Triggers\Trigger;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Apps\Brevo\BrevoOptions;
use App\Services\Integrations\Apps\Brevo\Nodes\AbstractBrevoNode;
use App\Services\Integrations\Apps\Brevo\Nodes\BrevoAddContactsToListNode;
use App\Services\Integrations\Apps\Brevo\Nodes\BrevoCreateOrUpdateContactNode;
use App\Services\Integrations\Apps\Brevo\Nodes\BrevoDeleteContactNode;
use App\Services\Integrations\Apps\Brevo\Nodes\BrevoListCampaignsNode;
use App\Services\Integrations\Apps\Brevo\Nodes\BrevoListContactsNode;
use App\Services\Integrations\Apps\Brevo\Nodes\BrevoSendEmailNode;
use App\Services\Integrations\Apps\Brevo\Nodes\BrevoSendSmsNode;
use App\Services\Integrations\Apps\Brevo\Nodes\BrevoTrackEventNode;
use App\Services\Integrations\Apps\Brevo\Nodes\BrevoUpdateContactNode;
use App\Services\Integrations\Options\NodeOptionsQuery;
use App\Services\Integrations\Registry\AsNode;
use App\Services\Integrations\Registry\NodeRegistry;
use App\Services\Triggers\Push\PushSources;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * @param  array<string, mixed>  $config
 *
 * @return array<string, mixed>
 */
function brevoConfig(array $config = []): array
{
    return $config;
}

/**
 * Answer Brevo. A key is "METHOD /path" under /v3 (a trailing * takes any id); the
 * value is the JSON body (null is a 204), a closure taking the request, or a
 * ready response. A route nobody answers is a 404, so a node that calls
 * something unexpected fails the test.
 *
 * @param  array<string, mixed>  $routes
 */
function fakeBrevo(array $routes): void
{
    Http::swap(new Factory);
    Http::fake(['api.brevo.com/*' => function (Request $request) use ($routes) {
        $key = $request->method().' '.preg_replace('~^/v3~', '', (string) parse_url($request->url(), PHP_URL_PATH));
        $route = array_key_exists($key, $routes) ? $key : collect(array_keys($routes))->first(fn (string $pattern): bool => Str::is($pattern, $key));

        if ($route === null) {
            return Http::response(['code' => 'document_not_found', 'message' => "Nothing fakes {$key}"], 404);
        }

        $answer = value($routes[$route], $request);

        return $answer instanceof PromiseInterface ? $answer : ($answer === null ? Http::response(null, 204) : Http::response($answer));
    }]);
}

/**
 * @return array<string, mixed>
 */
function brevoSent(string $route): array
{
    $found = array_values(array_filter(Http::recorded()->all(), fn (array $pair): bool => $pair[0]->method().' '.preg_replace('~^/v3~', '', (string) parse_url($pair[0]->url(), PHP_URL_PATH)) === $route));

    expect($found)->toHaveCount(1);

    return (array) json_decode($found[0][0]->body(), true);
}

/**
 * @param  array<string, mixed>  $extra
 *
 * @return array<string, mixed>
 */
function brevoContact(int $id = 1, array $extra = []): array
{
    return ['id' => $id, 'email' => "c{$id}@example.com", 'attributes' => ['FIRSTNAME' => 'Ada', 'LASTNAME' => 'Lovelace', 'SMS' => '+14155550123'], 'listIds' => [2, 3], 'emailBlacklisted' => false, 'smsBlacklisted' => false, 'createdAt' => now()->subMinute()->toIso8601String(), 'modifiedAt' => now()->toIso8601String(), ...$extra];
}

describe('brevo nodes', function (): void {
    it('registers the nodes under the brevo connector', function (): void {
        $registry = resolve(NodeRegistry::class);
        $types = array_filter(array_column($registry->descriptors(), 'type'), fn (string $type): bool => str_starts_with($type, 'brevo_'));

        expect(count($types))->toBeGreaterThanOrEqual(20);

        foreach ($types as $type) {
            expect($registry->resolve($type))->toBeInstanceOf(AbstractBrevoNode::class)->and(AsNode::of($registry->resolve($type)::class)?->category)->toBe('brevo');
        }
    });

    it('adds or updates a contact with the key header, lists and names, then reads them back', function (): void {
        fakeBrevo(['POST /contacts' => ['id' => 7], 'GET /contacts/ada%40example.com' => brevoContact(7)]);

        $output = (new BrevoCreateOrUpdateContactNode)->execute(appContext('brevo', ['api_key' => 'brevo_key']), brevoConfig(['email' => ' Ada@Example.com ', 'first_name' => 'Ada', 'phone' => '+14155550123', 'attributes' => '{"COMPANY": "Acme"}', 'list_ids' => [2, '3'], 'email_blocked' => 'no']));

        expect($output)->toMatchArray(['id' => 7, 'email' => 'c7@example.com', 'first_name' => 'Ada', 'phone' => '+14155550123', 'list_ids' => [2, 3], 'created' => true])
            ->and(brevoSent('POST /contacts'))->toBe(['email' => 'ada@example.com', 'attributes' => ['COMPANY' => 'Acme', 'FIRSTNAME' => 'Ada', 'SMS' => '+14155550123'], 'listIds' => [2, 3], 'updateEnabled' => true, 'emailBlacklisted' => false]);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('api-key', 'brevo_key'));

        fakeBrevo(['POST /contacts' => null, 'GET /contacts/ada%40example.com' => brevoContact(7)]);
        expect((new BrevoCreateOrUpdateContactNode)->execute(appContext('brevo', ['api_key' => 'brevo_key']), brevoConfig(['email' => 'ada@example.com']))['created'])->toBeFalse();
    });

    it('updates by email or id and refuses an update that changes nothing', function (): void {
        fakeBrevo(['PUT /contacts/ada%40example.com' => null, 'GET /contacts/ada%40example.com' => brevoContact(7), 'PUT /contacts/7' => null, 'GET /contacts/7' => brevoContact(7)]);
        $node = new BrevoUpdateContactNode;

        $node->execute(appContext('brevo', ['api_key' => 'brevo_key']), brevoConfig(['contact' => 'ada@example.com', 'add_to_lists' => '4', 'remove_from_lists' => '2, 3', 'last_name' => 'Byron']));
        expect(brevoSent('PUT /contacts/ada%40example.com'))->toBe(['attributes' => ['LASTNAME' => 'Byron'], 'listIds' => [4], 'unlinkListIds' => [2, 3]]);

        $node->execute(appContext('brevo', ['api_key' => 'brevo_key']), brevoConfig(['contact' => '7', 'email_blocked' => 'yes']));
        expect(brevoSent('PUT /contacts/7'))->toBe(['emailBlacklisted' => true])
            ->and(fn (): array => $node->execute(appContext('brevo', ['api_key' => 'brevo_key']), brevoConfig(['contact' => '7'])))->toThrow(InvalidArgumentException::class, 'Change at least one thing')
            ->and(fn (): array => $node->execute(appContext('brevo', ['api_key' => 'brevo_key']), brevoConfig(['contact' => 'not-an-email', 'last_name' => 'x'])))->toThrow(InvalidArgumentException::class, 'is not an email address');
    });

    it('lists contacts newest first across pages and cuts them at the creation time asked for', function (): void {
        fakeBrevo(['GET /contacts' => ['contacts' => [brevoContact(3), brevoContact(2), brevoContact(1, ['createdAt' => '2020-01-01T00:00:00Z'])], 'count' => 3]]);

        $output = (new BrevoListContactsNode)->execute(appContext('brevo', ['api_key' => 'brevo_key']), brevoConfig(['created_after' => now()->subHour()->toIso8601String(), 'modified_after' => '2026-03-01 00:00:00']));

        expect(array_column($output['contacts'], 'id'))->toBe([3, 2]);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'sort=desc') && str_contains(urldecode($request->url()), 'modifiedSince=2026-03-01T00:00:00') && str_contains($request->url(), 'limit=50'));
    });

    it('reads a list\'s contacts from its own path', function (): void {
        fakeBrevo(['GET /contacts/lists/4/contacts' => ['contacts' => [brevoContact(1)], 'count' => 1]]);

        (new BrevoListContactsNode)->execute(appContext('brevo', ['api_key' => 'brevo_key']), brevoConfig(['list_id' => 4]));

        Http::assertSent(fn (Request $request): bool => str_contains((string) parse_url($request->url(), PHP_URL_PATH), '/contacts/lists/4/contacts'));
    });

    it('adds contacts to a list by email, checking each one', function (): void {
        fakeBrevo(['POST /contacts/lists/4/contacts/add' => ['contacts' => ['success' => ['a@x.co', 'b@x.co'], 'failure' => []]]]);
        $node = new BrevoAddContactsToListNode;

        $output = $node->execute(appContext('brevo', ['api_key' => 'brevo_key']), brevoConfig(['list_id' => 4, 'emails' => ['a@x.co', 'B@x.co', 'a@x.co']]));

        expect($output)->toBe(['added' => 2, 'failed' => [], 'list_id' => 4])
            ->and(brevoSent('POST /contacts/lists/4/contacts/add'))->toBe(['emails' => ['a@x.co', 'b@x.co']])
            ->and(fn (): array => $node->execute(appContext('brevo', ['api_key' => 'brevo_key']), brevoConfig(['list_id' => 4, 'emails' => 'a@x.co, nope'])))->toThrow(InvalidArgumentException::class, 'is not an email address')
            ->and(fn (): array => $node->execute(appContext('brevo', ['api_key' => 'brevo_key']), brevoConfig(['list_id' => 4, 'emails' => ''])))->toThrow(InvalidArgumentException::class, 'between 1 and 150');
    });

    it('sends a transactional email from a verified sender, a template or a written message', function (): void {
        fakeBrevo(['POST /smtp/email' => ['messageId' => '<abc@smtp-relay.mailin.fr>']]);
        $node = new BrevoSendEmailNode;
        $run = appContext('brevo', ['api_key' => 'brevo_key']);
        $at = now()->addDay()->startOfSecond();

        $output = $node->execute($run, brevoConfig(['sender_email' => 'hello@acme.com', 'sender_name' => 'Acme', 'to' => 'ada@example.com, bob@example.com', 'subject' => "Hi\r\nBcc: x@y.z", 'html' => '<p>Hello</p>', 'tags' => 'welcome', 'send_at' => $at->toIso8601String(), 'attachments' => ['https://x.test/a.pdf']]));

        expect($output)->toMatchArray(['sent' => true, 'message_id' => '<abc@smtp-relay.mailin.fr>', 'to' => ['ada@example.com', 'bob@example.com'], 'scheduled' => true])
            ->and(brevoSent('POST /smtp/email'))->toBe([
                'sender' => ['email' => 'hello@acme.com', 'name' => 'Acme'],
                'to' => [['email' => 'ada@example.com'], ['email' => 'bob@example.com']],
                'subject' => 'Hi Bcc: x@y.z',
                'htmlContent' => '<p>Hello</p>',
                'tags' => ['welcome'],
                'scheduledAt' => $at->utc()->toIso8601String(),
                'attachment' => [['url' => 'https://x.test/a.pdf']],
            ]);

        fakeBrevo(['POST /smtp/email' => ['messageId' => 'm2']]);
        $node->execute($run, brevoConfig(['sender_email' => 'hello@acme.com', 'to' => 'ada@example.com', 'template_id' => 12, 'params' => '{"name": "Ada"}', 'html' => 'ignored']));
        expect(brevoSent('POST /smtp/email'))->toBe(['sender' => ['email' => 'hello@acme.com'], 'to' => [['email' => 'ada@example.com']], 'templateId' => 12, 'params' => ['name' => 'Ada']])
            ->and(fn (): array => $node->execute($run, brevoConfig(['sender_email' => 'hello@acme.com', 'to' => 'ada@example.com', 'subject' => 'x'])))->toThrow(InvalidArgumentException::class, 'some content or a template')
            ->and(fn (): array => $node->execute($run, brevoConfig(['sender_email' => 'hello@acme.com', 'to' => '', 'subject' => 'x', 'html' => 'y'])))->toThrow(InvalidArgumentException::class, 'At least one recipient')
            ->and(fn (): array => $node->execute($run, brevoConfig(['sender_email' => 'hello@acme.com', 'to' => 'a@b.co', 'subject' => 'x', 'html' => 'y', 'send_at' => '2020-01-01 10:00:00'])))->toThrow(InvalidArgumentException::class, 'in the future');
    });

    it('sends a text with a checked sender and number', function (): void {
        fakeBrevo(['POST /transactionalSMS/sms' => ['messageId' => 55, 'usedCredits' => 1, 'remainingCredits' => 99]]);
        $node = new BrevoSendSmsNode;

        $output = $node->execute(appContext('brevo', ['api_key' => 'brevo_key']), brevoConfig(['sender' => 'Acme', 'recipient' => '+1 (415) 555-0199', 'content' => 'Your code is 1234']));

        expect($output)->toMatchArray(['sent' => true, 'message_id' => 55, 'credits_left' => 99, 'recipient' => '14155550199'])
            ->and(brevoSent('POST /transactionalSMS/sms'))->toBe(['sender' => 'Acme', 'recipient' => '14155550199', 'content' => 'Your code is 1234', 'type' => 'transactional'])
            ->and(fn (): array => $node->execute(appContext('brevo', ['api_key' => 'brevo_key']), brevoConfig(['sender' => 'A very long sender', 'recipient' => '+14155550199', 'content' => 'x'])))->toThrow(InvalidArgumentException::class, 'up to 11 letters')
            ->and(fn (): array => $node->execute(appContext('brevo', ['api_key' => 'brevo_key']), brevoConfig(['sender' => 'Acme', 'recipient' => '555', 'content' => 'x'])))->toThrow(InvalidArgumentException::class, 'international phone number');
    });

    it('tracks an event for a contact', function (): void {
        fakeBrevo(['POST /events' => null]);

        (new BrevoTrackEventNode)->execute(appContext('brevo', ['api_key' => 'brevo_key']), brevoConfig(['event_name' => 'order_placed', 'email' => 'ada@example.com', 'properties' => '{"total": 49}']));

        expect(brevoSent('POST /events'))->toBe(['event_name' => 'order_placed', 'identifiers' => ['email_id' => 'ada@example.com'], 'event_properties' => ['total' => 49]]);
    });

    it('lists sent campaigns with their statistics, and deletes a contact by email path', function (): void {
        fakeBrevo(['GET /emailCampaigns' => ['campaigns' => [['id' => 5, 'name' => 'March', 'subject' => 'News', 'status' => 'sent', 'sentDate' => '2026-03-01T09:00:00Z', 'sender' => ['email' => 'hello@acme.com'], 'statistics' => ['globalStats' => ['delivered' => 100, 'uniqueViews' => 40, 'uniqueClicks' => 10, 'unsubscriptions' => 1]]]], 'count' => 1], 'DELETE /contacts/ada%40example.com' => null]);

        $output = (new BrevoListCampaignsNode)->execute(appContext('brevo', ['api_key' => 'brevo_key']), brevoConfig());
        $deleted = (new BrevoDeleteContactNode)->execute(appContext('brevo', ['api_key' => 'brevo_key']), brevoConfig(['contact' => 'Ada@Example.com']));

        expect($output['campaigns'][0])->toMatchArray(['id' => 5, 'status' => 'sent', 'sender' => 'hello@acme.com', 'delivered' => 100, 'opens' => 40, 'clicks' => 10, 'unsubscribed' => 1])
            ->and($deleted['deleted'])->toBeTrue();
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'status=sent') && str_contains($request->url(), 'statistics=globalStats'));
    });

    it('says what Brevo said when it refuses', function (): void {
        fakeBrevo(['POST /contacts' => fn () => Http::response(['code' => 'invalid_parameter', 'message' => 'Invalid email address'], 400)]);

        expect(fn (): array => (new BrevoCreateOrUpdateContactNode)->execute(appContext('brevo', ['api_key' => 'brevo_key']), brevoConfig(['email' => 'a@b.co'])))->toThrow(RuntimeException::class, 'Brevo error: Invalid email address (invalid_parameter).');
    });
});

describe('brevo dropdowns', function (): void {
    it('lists contact lists with their size and verified senders by address', function (): void {
        fakeBrevo([
            'GET /contacts/lists' => ['lists' => [['id' => 4, 'name' => 'Newsletter', 'uniqueSubscribers' => 120]], 'count' => 120],
            'GET /senders' => ['senders' => [['id' => 1, 'name' => 'Acme', 'email' => 'hello@acme.com', 'active' => true], ['id' => 2, 'name' => 'Old', 'email' => 'old@acme.com', 'active' => false]]],
        ]);
        $query = new NodeOptionsQuery(Workspace::factory()->create(), User::factory()->create(), [], 'brevo_key');
        $source = resolve(BrevoOptions::class);

        expect($source->load('brevo.lists', $query)->toArray())->toBe(['options' => [['value' => '4', 'label' => 'Newsletter', 'description' => '120 contacts']], 'next_cursor' => '50'])
            ->and($source->load('brevo.senders', $query)->toArray()['options'])->toBe([['value' => 'hello@acme.com', 'label' => 'hello@acme.com', 'description' => 'Acme']]);
    });
});

describe('brevo triggers', function (): void {
    it('polls new contacts: a baseline first, then one run for each', function (): void {
        Queue::fake([FireTriggerEventJob::class]);
        $workspace = Workspace::factory()->create();
        $owner = $workspace->owner;
        $workflow = appWorkflow($workspace);
        $credential = connectAccount('brevo', ['api_key' => 'brevo_key'], $workspace);

        publishAppGraph($workflow, [
            'nodes' => [
                ['key' => 'start', 'type' => 'brevo_list_contacts', 'config' => ['credential_id' => $credential->id, 'activate' => true]],
                ['key' => 'next', 'type' => 'transform', 'config' => ['mapping' => []]],
            ],
            'edges' => [['from' => 'start', 'to' => 'next']],
        ]);

        $trigger = Trigger::query()->where('target_id', $workflow->id)->where('trigger_node_key', 'start')->firstOrFail();
        $poll = fn (array $ids) => fakeBrevo(['GET /contacts' => ['contacts' => array_map(fn (int $id): array => brevoContact($id), $ids), 'count' => count($ids)]]);

        $poll([1]);
        pollNow(new PollTriggerJob($trigger));
        expect($trigger->events()->where('status', 'queued')->count())->toBe(0);

        $poll([3, 2, 1]);
        pollNow(new PollTriggerJob($trigger->fresh()));

        expect($trigger->events()->where('status', 'queued')->get()->pluck('payload.id')->sort()->values()->all())->toBe([2, 3]);
    });

    it('makes every edit of a contact its own event, and polls only', function (): void {
        $node = resolve(NodeRegistry::class)->resolve('brevo_list_updated_contacts');

        expect($node->triggerItemId(['id' => 1, 'modified_at' => 'a']))->not->toBe($node->triggerItemId(['id' => 1, 'modified_at' => 'b']))
            ->and(resolve(PushSources::class)->source('brevo'))->toBeNull();
    });
});
