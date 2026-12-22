<?php

declare(strict_types=1);

use App\Jobs\Triggers\FireTriggerEventJob;
use App\Jobs\Triggers\PollTriggerJob;
use App\Jobs\Triggers\SyncTriggerSubscriptionJob;
use App\Models\Triggers\Trigger;
use App\Models\Triggers\TriggerSubscription;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

const NOTION_TEST_DB = '11111111-2222-4333-8444-555555555555';

/**
 * A published workflow whose first step is a Notion reader node switched on as
 * a trigger, with Notion push on and its subscription synced.
 *
 * @param  array<string, mixed>  $nodeConfig
 */
function notionTrigger(string $nodeType, array $nodeConfig = [], ?string $workspaceId = 'W1'): Trigger
{
    config(['triggers.push.notion.enabled' => true, 'triggers.push.notion.verification_token' => 'secret_verify']);
    Queue::fake([FireTriggerEventJob::class, PollTriggerJob::class]);

    $workspace = Workspace::factory()->create();
    $workflow = appWorkflow($workspace);
    $credential = connectAccount('notion', array_filter(['access_token' => 'secret_test', 'workspace_id' => $workspaceId]), $workspace);

    publishAppGraph($workflow, [
        'nodes' => [
            ['key' => 'start', 'type' => $nodeType, 'config' => ['credential_id' => $credential->id, 'activate' => true, ...$nodeConfig]],
            ['key' => 'next', 'type' => 'transform', 'config' => ['mapping' => []]],
        ],
        'edges' => [['from' => 'start', 'to' => 'next']],
    ]);

    $trigger = Trigger::query()->where('target_id', $workflow->id)->where('trigger_node_key', 'start')->firstOrFail();
    dispatch_sync(new SyncTriggerSubscriptionJob($trigger->id));

    return $trigger->fresh();
}

/**
 * Deliver a Notion webhook the way Notion does: signed with the token.
 *
 * @param  array<string, mixed>  $overrides
 */
function notionWebhook(string $type, array $overrides = [], string $id = 'evt-1', ?string $secret = 'secret_verify'): TestResponse
{
    $json = json_encode(['id' => $id, 'type' => $type, 'workspace_id' => 'W1', 'entity' => ['id' => 'p1', 'type' => 'page'], 'data' => [], ...$overrides]);

    return test()->call('POST', '/api/hooks/apps/notion', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_NOTION_SIGNATURE' => 'sha256='.hash_hmac('sha256', $json, (string) $secret),
    ], $json);
}

describe('instant delivery: a webhook wakes the trigger\'s own poll', function (): void {
    it('polls when something happens that the trigger is about', function (string $nodeType, string $event): void {
        $trigger = notionTrigger($nodeType, ['database' => NOTION_TEST_DB, 'page' => 'cccccccc-cccc-4ccc-8ccc-cccccccccccc']);

        notionWebhook($event, ['data' => ['parent' => ['id' => NOTION_TEST_DB, 'type' => 'database']]])->assertOk();

        Queue::assertPushed(PollTriggerJob::class, fn (PollTriggerJob $job): bool => $job->trigger->is($trigger));
        expect(TriggerSubscription::query()->where('trigger_id', $trigger->id)->first()->routing_key)->toBe('W1');
    })->with([
        'new item' => ['notion_list_new_database_items', 'page.created'],
        'edited item' => ['notion_list_updated_database_items', 'page.properties_updated'],
        'edited content' => ['notion_list_updated_pages', 'page.content_updated'],
        'new page' => ['notion_list_new_pages', 'page.created'],
        'new database' => ['notion_list_new_databases', 'database.created'],
        'comment' => ['notion_list_new_comments', 'comment.created'],
    ]);

    it('ignores a change in another database', function (): void {
        notionTrigger('notion_list_new_database_items', ['database' => NOTION_TEST_DB]);

        notionWebhook('page.created', ['data' => ['parent' => ['id' => '99999999-9999-4999-8999-999999999999', 'type' => 'database']]])->assertOk();

        Queue::assertNotPushed(PollTriggerJob::class);
    });

    it('ignores a comment on another page', function (): void {
        notionTrigger('notion_list_new_comments', ['page' => 'cccccccc-cccc-4ccc-8ccc-cccccccccccc']);

        notionWebhook('comment.created', ['data' => ['page_id' => 'dddddddd-dddd-4ddd-8ddd-dddddddddddd']])->assertOk();
        Queue::assertNotPushed(PollTriggerJob::class);

        notionWebhook('comment.created', ['data' => ['page_id' => 'cccccccc-cccc-4ccc-8ccc-cccccccccccc']], 'evt-2')->assertOk();
        Queue::assertPushed(PollTriggerJob::class);
    });

    it('ignores an event of another kind, and one for another workspace', function (): void {
        notionTrigger('notion_list_new_database_items', ['database' => NOTION_TEST_DB]);

        notionWebhook('page.deleted')->assertOk();
        notionWebhook('page.created', ['workspace_id' => 'OTHER'], 'evt-2')->assertOk();

        Queue::assertNotPushed(PollTriggerJob::class);
        Queue::assertNotPushed(FireTriggerEventJob::class);
    });

    it('handles the same delivery once', function (): void {
        notionTrigger('notion_list_new_pages');

        notionWebhook('page.created')->assertOk();
        notionWebhook('page.created')->assertOk();

        Queue::assertPushed(PollTriggerJob::class, 1);
    });

    it('does not trust a delivery with a missing or wrong signature', function (): void {
        notionTrigger('notion_list_new_pages');

        notionWebhook('page.created', secret: 'guess')->assertUnauthorized();
        test()->postJson('/api/hooks/apps/notion', ['id' => 'x', 'type' => 'page.created', 'workspace_id' => 'W1'])->assertUnauthorized();

        Queue::assertNotPushed(PollTriggerJob::class);
    });

    it('answers the verification request, and logs the token while none is set', function (): void {
        config(['triggers.push.notion.enabled' => true, 'triggers.push.notion.verification_token' => 'secret_verify']);
        Log::spy();

        test()->postJson('/api/hooks/apps/notion', ['verification_token' => 'secret_verify'])->assertOk()->assertJson(['ok' => true]);
        Log::shouldNotHaveReceived('info');

        // Not set yet: the request is still answered, and the operator reads the token from the log.
        config(['triggers.push.notion.verification_token' => null]);
        test()->postJson('/api/hooks/apps/notion', ['verification_token' => 'secret_from_notion'])->assertOk();
        Log::shouldHaveReceived('info')->once()->withArgs(fn (string $message, array $context): bool => $context === ['verification_token' => 'secret_from_notion']);

        // Events stay refused until the token is set.
        notionWebhook('page.created', secret: 'secret_from_notion')->assertUnauthorized();
    });

    it('keeps polling when push is off or the account has no workspace id', function (): void {
        $withoutWorkspace = notionTrigger('notion_list_new_pages', workspaceId: null);

        expect(TriggerSubscription::query()->where('trigger_id', $withoutWorkspace->id)->where('status', 'active')->exists())->toBeFalse();

        config(['triggers.push.notion.enabled' => false]);
        test()->postJson('/api/hooks/apps/notion', ['verification_token' => 'x'])->assertNotFound();
    });

    it('leaves new workspace members to the timer: notion sends nothing for them', function (): void {
        $trigger = notionTrigger('notion_list_new_users');

        expect(TriggerSubscription::query()->where('trigger_id', $trigger->id)->exists())->toBeFalse();
    });
});
