<?php

declare(strict_types=1);

use App\Data\Integrations\NodeContext;
use App\Exceptions\Integrations\ConnectorFailed;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Apps\Slack\Nodes\SlackCreateChannelNode;
use App\Services\Integrations\Apps\Slack\Nodes\SlackDeleteMessageNode;
use App\Services\Integrations\Apps\Slack\Nodes\SlackGetChannelHistoryNode;
use App\Services\Integrations\Apps\Slack\Nodes\SlackInviteToChannelNode;
use App\Services\Integrations\Apps\Slack\Nodes\SlackListChannelsNode;
use App\Services\Integrations\Apps\Slack\Nodes\SlackListUsersNode;
use App\Services\Integrations\Apps\Slack\Nodes\SlackPostMessageNode;
use App\Services\Integrations\Apps\Slack\Nodes\SlackScheduleMessageNode;
use App\Services\Integrations\Apps\Slack\Nodes\SlackSendDirectMessageNode;
use App\Services\Integrations\Apps\Slack\Nodes\SlackUploadFileNode;
use App\Services\Integrations\Registry\AsNode;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    syncSetup('connectors');
    $this->workspace = Workspace::factory()->create();
    $this->credential = ConnectorCredential::query()->create([
        'workspace_id' => $this->workspace->id,
        'connector_id' => Connector::query()->where('key', 'slack')->sole()->id,
        'name' => 'Main',
        'data' => ['access_token' => 'xoxb-test'],
    ]);
    $this->context = new NodeContext($this->workspace->id);
});

it('registers every slack node under its own type string', function (): void {
    $registry = resolve(NodeRegistry::class);

    $types = [
        'slack_post_message' => SlackPostMessageNode::class,
        'slack_list_channels' => SlackListChannelsNode::class,
        'slack_create_channel' => SlackCreateChannelNode::class,
        'slack_invite_to_channel' => SlackInviteToChannelNode::class,
        'slack_get_channel_history' => SlackGetChannelHistoryNode::class,
        'slack_upload_file' => SlackUploadFileNode::class,
        'slack_list_users' => SlackListUsersNode::class,
    ];

    foreach ($types as $type => $class) {
        expect($registry->has($type))->toBeTrue();
        $node = $registry->resolve($type);
        expect($node)->toBeInstanceOf($class);
        expect(AsNode::of($node::class)?->category)->toBe('slack');
    }
});

it('posts a message with the bearer token and required fields', function (): void {
    Http::fake(['slack.com/api/chat.postMessage' => Http::response(['ok' => true, 'ts' => '123.456', 'channel' => 'C1'])]);

    $output = new SlackPostMessageNode()->execute($this->context, [
        'channel' => 'C1',
        'text' => 'hello',
    ]);

    expect($output)->toBe(['ok' => true, 'ts' => '123.456', 'channel' => 'C1']);

    Http::assertSent(fn ($request): bool => $request->url() === 'https://slack.com/api/chat.postMessage'
        && $request->hasHeader('Authorization', 'Bearer xoxb-test')
        && $request['channel'] === 'C1'
        && $request['text'] === 'hello');
});

it('throws when slack answers ok:false, even with an HTTP 200', function (): void {
    Http::fake(['slack.com/api/chat.postMessage' => Http::response(['ok' => false, 'error' => 'channel_not_found'])]);

    expect(fn (): array => new SlackPostMessageNode()->execute($this->context, ['channel' => 'C1', 'text' => 'hi']))
        ->toThrow(RuntimeException::class, 'channel_not_found');
});

it('throws when no slack account is connected', function (): void {
    $this->credential->delete();

    expect(fn (): array => new SlackPostMessageNode()->execute($this->context, ['channel' => 'C1', 'text' => 'hi']))
        ->toThrow(ConnectorFailed::class, 'Connect a Slack account');
});

it('lists channels with optional filters as query params', function (): void {
    Http::fake(['slack.com/api/conversations.list*' => Http::response(['ok' => true, 'channels' => []])]);

    new SlackListChannelsNode()->execute($this->context, ['types' => 'public_channel', 'limit' => 50]);

    Http::assertSent(fn ($request): bool => str_contains($request->url(), 'conversations.list')
        && $request['types'] === 'public_channel'
        && $request['limit'] == 50);
});

it('creates a channel', function (): void {
    Http::fake(['slack.com/api/conversations.create' => Http::response(['ok' => true, 'channel' => ['id' => 'C2']])]);

    $output = new SlackCreateChannelNode()->execute($this->context, ['name' => 'new-channel']);

    expect($output['channel']['id'])->toBe('C2');
});

it('invites users to a channel', function (): void {
    Http::fake(['slack.com/api/conversations.invite' => Http::response(['ok' => true, 'channel' => ['id' => 'C1']])]);

    new SlackInviteToChannelNode()->execute($this->context, ['channel' => 'C1', 'users' => 'U1,U2']);

    Http::assertSent(fn ($request): bool => $request['users'] === 'U1,U2');
});

it('gets channel history', function (): void {
    Http::fake(['slack.com/api/conversations.history*' => Http::response(['ok' => true, 'messages' => [['text' => 'hi']]])]);

    $output = new SlackGetChannelHistoryNode()->execute($this->context, ['channel' => 'C1', 'limit' => 10]);

    expect($output['messages'])->toBe([['text' => 'hi']]);
});

it('uploads a file in the three steps Slack now needs', function (): void {
    Http::fake([
        'slack.com/api/files.getUploadURLExternal*' => Http::response(['ok' => true, 'upload_url' => 'https://files.slack.com/upload/v1/abc', 'file_id' => 'F1']),
        'files.slack.com/upload/v1/abc' => Http::response('OK - 14'),
        'slack.com/api/files.completeUploadExternal' => Http::response(['ok' => true, 'files' => [['id' => 'F1', 'title' => 'Notes']]]),
    ]);

    $output = new SlackUploadFileNode()->execute($this->context, [
        'channels' => ['C1', 'C2'],
        'content' => 'file body text',
        'filename' => 'notes.txt',
        'title' => 'Notes',
        'initial_comment' => 'Here you go',
    ]);

    expect($output['file']['id'])->toBe('F1')->and($output['files'])->toHaveCount(1);
    Http::assertSent(fn ($request): bool => str_contains($request->url(), 'files.getUploadURLExternal')
        && str_contains($request->url(), 'filename=notes.txt')
        && str_contains($request->url(), 'length=14'));
    Http::assertSent(fn ($request): bool => $request->url() === 'https://files.slack.com/upload/v1/abc'
        && $request->body() === 'file body text'
        && ! $request->hasHeader('Authorization'));
    Http::assertSent(fn ($request): bool => str_ends_with($request->url(), 'files.completeUploadExternal')
        && $request['files'] === [['id' => 'F1', 'title' => 'Notes']]
        && $request['channels'] === 'C1,C2'
        && $request['initial_comment'] === 'Here you go');
});

it('uploads with a default file name and no comment', function (): void {
    Http::fake([
        'slack.com/api/files.getUploadURLExternal*' => Http::response(['ok' => true, 'upload_url' => 'https://files.slack.com/upload/v1/abc', 'file_id' => 'F2']),
        'files.slack.com/*' => Http::response('OK'),
        'slack.com/api/files.completeUploadExternal' => Http::response(['ok' => true, 'files' => [['id' => 'F2']]]),
    ]);

    new SlackUploadFileNode()->execute($this->context, ['channels' => 'C1', 'content' => 'x']);

    Http::assertSent(fn ($request): bool => str_contains($request->url(), 'filename=upload.txt'));
    Http::assertSent(fn ($request): bool => str_ends_with($request->url(), 'completeUploadExternal') && ! isset($request['initial_comment']) && $request['files'] === [['id' => 'F2']]);
});

it('stops when the upload address refuses the file', function (): void {
    Http::fake([
        'slack.com/api/files.getUploadURLExternal*' => Http::response(['ok' => true, 'upload_url' => 'https://files.slack.com/upload/v1/abc', 'file_id' => 'F3']),
        'files.slack.com/*' => Http::response('nope', 500),
    ]);

    new SlackUploadFileNode()->execute($this->context, ['channels' => 'C1', 'content' => 'x']);
})->throws(RuntimeException::class, 'the upload address answered 500');

it('lists users', function (): void {
    Http::fake(['slack.com/api/users.list*' => Http::response(['ok' => true, 'members' => [['id' => 'U1']]])]);

    $output = new SlackListUsersNode()->execute($this->context, []);

    expect($output['members'])->toBe([['id' => 'U1']]);
});

dataset('slack actions', [
    'update message' => ['SlackUpdateMessageNode', ['channel' => 'C1', 'ts' => '1.1', 'text' => 'new'], 'POST', 'chat.update', ['channel' => 'C1', 'ts' => '1.1', 'text' => 'new']],
    'delete message' => ['SlackDeleteMessageNode', ['channel' => 'C1', 'ts' => '1.1'], 'POST', 'chat.delete', ['channel' => 'C1', 'ts' => '1.1']],
    'add reaction' => ['SlackAddReactionNode', ['channel' => 'C1', 'ts' => '1.1', 'emoji' => ':white_check_mark:'], 'POST', 'reactions.add', ['channel' => 'C1', 'timestamp' => '1.1', 'name' => 'white_check_mark']],
    'remove reaction' => ['SlackRemoveReactionNode', ['channel' => 'C1', 'ts' => '1.1', 'emoji' => 'eyes'], 'POST', 'reactions.remove', ['channel' => 'C1', 'timestamp' => '1.1', 'name' => 'eyes']],
    'message link' => ['SlackGetMessageLinkNode', ['channel' => 'C1', 'ts' => '1.1'], 'GET', 'chat.getPermalink', ['channel' => 'C1', 'message_ts' => '1.1']],
    'ephemeral message' => ['SlackSendEphemeralMessageNode', ['channel' => 'C1', 'user' => 'U1', 'text' => 'psst'], 'POST', 'chat.postEphemeral', ['channel' => 'C1', 'user' => 'U1', 'text' => 'psst']],
    'thread replies' => ['SlackGetThreadRepliesNode', ['channel' => 'C1', 'thread_ts' => '1.1'], 'GET', 'conversations.replies', ['channel' => 'C1', 'ts' => '1.1', 'limit' => 100]],
    'channel info' => ['SlackGetChannelInfoNode', ['channel' => 'C1'], 'GET', 'conversations.info', ['channel' => 'C1', 'include_num_members' => 'true']],
    'join channel' => ['SlackJoinChannelNode', ['channel' => 'C1'], 'POST', 'conversations.join', ['channel' => 'C1']],
    'archive channel' => ['SlackArchiveChannelNode', ['channel' => 'C1'], 'POST', 'conversations.archive', ['channel' => 'C1']],
    'rename channel' => ['SlackRenameChannelNode', ['channel' => 'C1', 'name' => 'launch'], 'POST', 'conversations.rename', ['channel' => 'C1', 'name' => 'launch']],
    'channel topic' => ['SlackSetChannelTopicNode', ['channel' => 'C1', 'topic' => 'Ship it'], 'POST', 'conversations.setTopic', ['channel' => 'C1', 'topic' => 'Ship it']],
    'channel purpose' => ['SlackSetChannelPurposeNode', ['channel' => 'C1', 'purpose' => 'Launch work'], 'POST', 'conversations.setPurpose', ['channel' => 'C1', 'purpose' => 'Launch work']],
    'remove from channel' => ['SlackRemoveFromChannelNode', ['channel' => 'C1', 'user' => 'U1'], 'POST', 'conversations.kick', ['channel' => 'C1', 'user' => 'U1']],
    'pin message' => ['SlackPinMessageNode', ['channel' => 'C1', 'ts' => '1.1'], 'POST', 'pins.add', ['channel' => 'C1', 'timestamp' => '1.1']],
    'unpin message' => ['SlackUnpinMessageNode', ['channel' => 'C1', 'ts' => '1.1'], 'POST', 'pins.remove', ['channel' => 'C1', 'timestamp' => '1.1']],
    'get user' => ['SlackGetUserNode', ['user' => 'U1'], 'GET', 'users.info', ['user' => 'U1']],
    'find user by email' => ['SlackFindUserByEmailNode', ['email' => ' ada@example.com '], 'GET', 'users.lookupByEmail', ['email' => 'ada@example.com']],
]);

it('calls the right Slack method with the right fields', function (string $class, array $config, string $method, string $endpoint, array $expected): void {
    Http::fake(['slack.com/api/*' => Http::response(['ok' => true])]);
    $node = resolve("App\\Services\\Integrations\\Apps\\Slack\\Nodes\\{$class}");

    $node->execute($this->context, $config);

    Http::assertSent(fn ($request): bool => $request->method() === $method
        && str_contains($request->url(), "slack.com/api/{$endpoint}")
        && collect($expected)->every(fn ($value, $key): bool => (string) $request[$key] === (string) $value));
})->with('slack actions');

it('registers every new slack node under the slack category', function (): void {
    $registry = resolve(NodeRegistry::class);

    foreach (['send_direct_message', 'update_message', 'delete_message', 'add_reaction', 'remove_reaction', 'get_message_link', 'send_ephemeral_message',
        'get_thread_replies', 'get_channel_info', 'join_channel', 'archive_channel', 'rename_channel', 'set_channel_topic', 'set_channel_purpose',
        'remove_from_channel', 'pin_message', 'unpin_message', 'get_user', 'find_user_by_email', 'schedule_message',
        'list_new_channels', 'list_new_users', 'list_files', 'list_channel_joins', 'list_mentions'] as $suffix) {
        expect(AsNode::of($registry->resolve("slack_{$suffix}")::class)?->category)->toBe('slack');
    }
});

it('marks deleting, archiving and removing as destructive and reading as read', function (): void {
    $effect = fn (string $class): string => resolve("App\\Services\\Integrations\\Apps\\Slack\\Nodes\\{$class}")->effect([])->value;

    expect($effect('SlackDeleteMessageNode'))->toBe('destructive')
        ->and($effect('SlackArchiveChannelNode'))->toBe('destructive')
        ->and($effect('SlackRemoveFromChannelNode'))->toBe('destructive')
        ->and($effect('SlackSendDirectMessageNode'))->toBe('external')
        ->and($effect('SlackGetUserNode'))->toBe('read');
});

it('opens the direct message conversation first, then posts into it', function (): void {
    Http::fake([
        'slack.com/api/conversations.open' => Http::response(['ok' => true, 'channel' => ['id' => 'D9']]),
        'slack.com/api/chat.postMessage' => Http::response(['ok' => true, 'ts' => '1.1']),
    ]);

    $output = resolve(SlackSendDirectMessageNode::class)->execute($this->context, ['user' => 'U1', 'text' => 'hi']);

    expect($output['ts'])->toBe('1.1');
    Http::assertSent(fn ($request): bool => str_ends_with($request->url(), 'conversations.open') && $request['users'] === 'U1');
    Http::assertSent(fn ($request): bool => str_ends_with($request->url(), 'chat.postMessage') && $request['channel'] === 'D9' && $request['text'] === 'hi');
});

it('schedules a message for a time as a unix timestamp', function (): void {
    Http::fake(['slack.com/api/*' => Http::response(['ok' => true, 'scheduled_message_id' => 'Q1'])]);

    resolve(SlackScheduleMessageNode::class)->execute($this->context, [
        'channel' => 'C1', 'text' => 'later', 'post_at' => '2030-01-01T09:00:00Z',
    ]);

    Http::assertSent(fn ($request): bool => str_ends_with($request->url(), 'chat.scheduleMessage') && $request['post_at'] === 1893488400 && ! isset($request['thread_ts']));
});

it('posts rich blocks, a broadcast reply and no link previews only when asked', function (): void {
    Http::fake(['slack.com/api/*' => Http::response(['ok' => true])]);
    $node = new SlackPostMessageNode;

    $node->execute($this->context, ['channel' => 'C1', 'text' => 'plain']);
    $node->execute($this->context, [
        'channel' => 'C1', 'text' => 'rich', 'thread_ts' => '1.1', 'reply_broadcast' => true, 'unfurl_links' => false,
        'blocks' => [['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => '*hi*']]],
    ]);

    Http::assertSent(fn ($request): bool => $request['text'] === 'plain' && $request->data() === ['channel' => 'C1', 'text' => 'plain']);
    Http::assertSent(fn ($request): bool => $request['text'] === 'rich'
        && $request['reply_broadcast'] === true && $request['unfurl_links'] === false && $request['blocks'][0]['type'] === 'section');
});

it('does not broadcast a message that is not a thread reply', function (): void {
    Http::fake(['slack.com/api/*' => Http::response(['ok' => true])]);

    new SlackPostMessageNode()->execute($this->context, ['channel' => 'C1', 'text' => 'x', 'reply_broadcast' => true]);

    Http::assertSent(fn ($request): bool => ! isset($request['reply_broadcast']));
});

it('surfaces a slack error code from a new node', function (): void {
    Http::fake(['slack.com/api/*' => Http::response(['ok' => false, 'error' => 'message_not_found'])]);

    resolve(SlackDeleteMessageNode::class)->execute($this->context, ['channel' => 'C1', 'ts' => '9.9']);
})->throws(RuntimeException::class, 'Slack API error [chat.delete]: message_not_found');
