<?php

declare(strict_types=1);

use App\Contracts\Integrations\SupportsTriggerMode;
use App\Data\Integrations\NodeContext;
use App\Exceptions\Integrations\ConnectorFailed;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Apps\Gmail\Nodes\GmailAddLabelNode;
use App\Services\Integrations\Apps\Gmail\Nodes\GmailCreateDraftNode;
use App\Services\Integrations\Apps\Gmail\Nodes\GmailDeleteMessageNode;
use App\Services\Integrations\Apps\Gmail\Nodes\GmailGetMessageNode;
use App\Services\Integrations\Apps\Gmail\Nodes\GmailListLabelsNode;
use App\Services\Integrations\Apps\Gmail\Nodes\GmailListMessagesNode;
use App\Services\Integrations\Apps\Gmail\Nodes\GmailModifyMessageNode;
use App\Services\Integrations\Apps\Gmail\Nodes\GmailReplyToMessageNode;
use App\Services\Integrations\Apps\Gmail\Nodes\GmailSendEmailNode;
use App\Services\Integrations\Registry\AsNode;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    syncSetup('connectors');
    $this->workspace = Workspace::factory()->create();
    $this->credential = ConnectorCredential::query()->create([
        'workspace_id' => $this->workspace->id,
        'connector_id' => Connector::query()->where('key', 'gmail')->sole()->id,
        'name' => 'Main',
        'data' => ['access_token' => 'ya29-test'],
    ]);
});

/**
 * Run a Gmail node with the workspace's connected account.
 *
 * @param  array<string, mixed>  $config
 *
 * @return array<string, mixed>
 */
function runGmailNode(string $type, array $config = []): array
{
    return resolve(NodeRegistry::class)->resolve($type)->execute(new NodeContext(test()->workspace->id), $config);
}

/**
 * Expand a new email trigger item with the workspace's connected account.
 *
 * @param  array<string, mixed>  $item
 *
 * @return array<string, mixed>
 */
function expandGmailTriggerItem(array $item): array
{
    $node = resolve(NodeRegistry::class)->resolve('gmail_list_messages');
    assert($node instanceof SupportsTriggerMode);

    return $node->expandTriggerItem(new NodeContext(test()->workspace->id), [], $item);
}

/** Get the raw message a request carried, decoded from base64url. */
function decodedGmailRaw(string $raw): string
{
    return (string) base64_decode(strtr($raw, '-_', '+/'), true);
}

/** Get the body of a single-part message, decoded from its base64 transfer encoding. */
function decodedGmailBody(string $message): string
{
    return (string) base64_decode((string) preg_replace('/\s+/', '', explode("\r\n\r\n", $message, 2)[1]), true);
}

/** Encode text as Gmail sends message parts, in unpadded base64url. */
function gmailPart(string $text): string
{
    return rtrim(strtr(base64_encode($text), '+/', '-_'), '=');
}

it('registers every gmail node under its own type string', function (): void {
    $registry = resolve(NodeRegistry::class);

    $types = [
        'gmail_send_email' => GmailSendEmailNode::class,
        'gmail_list_messages' => GmailListMessagesNode::class,
        'gmail_get_message' => GmailGetMessageNode::class,
        'gmail_reply_to_message' => GmailReplyToMessageNode::class,
        'gmail_create_draft' => GmailCreateDraftNode::class,
        'gmail_delete_message' => GmailDeleteMessageNode::class,
        'gmail_modify_message' => GmailModifyMessageNode::class,
        'gmail_add_label' => GmailAddLabelNode::class,
        'gmail_list_labels' => GmailListLabelsNode::class,
    ];

    foreach ($types as $type => $class) {
        expect($registry->has($type))->toBeTrue();
        $node = $registry->resolve($type);
        expect($node)->toBeInstanceOf($class)
            ->and(AsNode::of($node::class)?->category)->toBe('gmail');
    }
});

it('sends an email with a base64url-encoded raw message', function (): void {
    Http::fake(['gmail.googleapis.com/*' => Http::response(['id' => 'm1', 'threadId' => 't1'])]);

    $output = runGmailNode('gmail_send_email', [
        'to' => 'a@example.com',
        'subject' => 'Hi',
        'body' => 'Hello there',
    ]);

    expect($output)->toBe(['id' => 'm1', 'threadId' => 't1']);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://gmail.googleapis.com/gmail/v1/users/me/messages/send'
        && $request->hasHeader('Authorization', 'Bearer ya29-test')
        && ! str_contains((string) $request['raw'], '+')
        && ! str_contains((string) $request['raw'], '/'));
});

it('throws when gmail answers a non-2xx status', function (): void {
    Http::fake(['gmail.googleapis.com/*' => Http::response(['error' => ['message' => 'Invalid Credentials']], 401)]);

    expect(fn (): array => runGmailNode('gmail_send_email', [
        'to' => 'a@example.com',
        'subject' => 'Hi',
        'body' => 'Hello there',
    ]))->toThrow(RuntimeException::class, 'Invalid Credentials');
});

it('throws when no gmail account is connected', function (): void {
    $this->credential->delete();

    expect(fn (): array => runGmailNode('gmail_list_labels'))->toThrow(ConnectorFailed::class, 'Connect a');
});

it('lists messages with the query and max_results as query params', function (): void {
    Http::fake(['gmail.googleapis.com/*' => Http::response(['messages' => []])]);

    runGmailNode('gmail_list_messages', ['query' => 'is:unread', 'max_results' => 5]);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/users/me/messages')
        && $request['q'] === 'is:unread'
        && (int) $request['maxResults'] === 5);
});

it('gets a message by id', function (): void {
    Http::fake(['gmail.googleapis.com/*' => Http::response(['id' => 'm1', 'snippet' => 'hi'])]);

    $output = runGmailNode('gmail_get_message', ['message_id' => 'm1']);

    expect($output)->toBe(['id' => 'm1', 'snippet' => 'hi']);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/users/me/messages/m1'));
});

it('replies to a message within the same thread', function (): void {
    Http::fake(['gmail.googleapis.com/*' => Http::response(['id' => 'm2', 'threadId' => 't1'])]);

    runGmailNode('gmail_reply_to_message', [
        'to' => 'a@example.com',
        'message_id' => 'm1',
        'thread_id' => 't1',
        'body' => 'reply body',
    ]);

    Http::assertSent(fn (Request $request): bool => ($request['threadId'] ?? null) === 't1');
});

it('creates a draft', function (): void {
    Http::fake(['gmail.googleapis.com/*' => Http::response(['id' => 'd1'])]);

    $output = runGmailNode('gmail_create_draft', [
        'to' => 'a@example.com',
        'subject' => 'Draft',
        'body' => 'draft body',
    ]);

    expect($output)->toBe(['id' => 'd1']);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/users/me/drafts') && isset($request['message']['raw']));
});

it('deletes (trashes) a message', function (): void {
    Http::fake(['gmail.googleapis.com/*' => Http::response(['id' => 'm1'])]);

    $output = runGmailNode('gmail_delete_message', ['message_id' => 'm1']);

    expect($output)->toBe(['trashed' => true, 'message_id' => 'm1']);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/users/me/messages/m1/trash'));
});

it('modifies labels on a message', function (): void {
    Http::fake(['gmail.googleapis.com/*' => Http::response(['id' => 'm1'])]);

    runGmailNode('gmail_modify_message', [
        'message_id' => 'm1',
        'add_label_ids' => ['STARRED'],
        'remove_label_ids' => ['UNREAD'],
    ]);

    Http::assertSent(fn (Request $request): bool => $request['addLabelIds'] === ['STARRED'] && $request['removeLabelIds'] === ['UNREAD']);
});

it('adds a label to a message', function (): void {
    Http::fake(['gmail.googleapis.com/*' => Http::response(['id' => 'm1'])]);

    runGmailNode('gmail_add_label', ['message_id' => 'm1', 'label_ids' => ['IMPORTANT']]);

    Http::assertSent(fn (Request $request): bool => $request['addLabelIds'] === ['IMPORTANT'] && $request['removeLabelIds'] === []);
});

it('lists labels', function (): void {
    Http::fake(['gmail.googleapis.com/*' => Http::response(['labels' => [['id' => 'INBOX']]])]);

    $output = runGmailNode('gmail_list_labels');

    expect($output['labels'])->toBe([['id' => 'INBOX']]);
});

it('registers the new gmail nodes', function (): void {
    foreach (['get_thread', 'send_draft', 'create_label', 'get_attachment'] as $suffix) {
        expect(resolve(NodeRegistry::class)->has("gmail_{$suffix}"))->toBeTrue();
    }
});

it('sends with cc, bcc and reply-to, and keeps the body intact in any language', function (): void {
    Http::fake(['gmail.googleapis.com/*' => Http::response(['id' => 'm1'])]);

    runGmailNode('gmail_send_email', [
        'to' => 'a@example.com, b@example.com',
        'cc' => 'c@example.com',
        'bcc' => 'd@example.com',
        'reply_to' => 'boss@example.com',
        'subject' => 'Hi',
        'body' => "Namaste नमस्ते\r\nLine two",
    ]);

    Http::assertSent(function (Request $request): bool {
        $message = decodedGmailRaw((string) $request['raw']);

        return str_contains($message, "To: a@example.com, b@example.com\r\n")
            && str_contains($message, "Cc: c@example.com\r\n")
            && str_contains($message, "Bcc: d@example.com\r\n")
            && str_contains($message, "Reply-To: boss@example.com\r\n")
            && str_contains($message, "Subject: Hi\r\n")
            && str_contains($message, 'Content-Type: text/plain; charset=UTF-8')
            && decodedGmailBody($message) === "Namaste नमस्ते\r\nLine two"
            && ! str_contains((string) $request['raw'], '=');
    });
});

it('encodes a non-english subject and cannot be made to add headers', function (): void {
    Http::fake(['gmail.googleapis.com/*' => Http::response(['id' => 'm1'])]);

    runGmailNode('gmail_send_email', [
        'to' => "a@example.com\r\nBcc: evil@example.com", 'subject' => 'Café रिपोर्ट', 'body' => 'x', 'is_html' => true,
    ]);

    Http::assertSent(function (Request $request): bool {
        $message = decodedGmailRaw((string) $request['raw']);

        return str_contains($message, 'Subject: =?UTF-8?B?')
            && ! str_contains($message, "\r\nBcc: evil@example.com")
            && str_contains($message, 'Content-Type: text/html; charset=UTF-8');
    });
});

it('sends attachments as a multipart message', function (): void {
    Http::fake(['gmail.googleapis.com/*' => Http::response(['id' => 'm1'])]);

    runGmailNode('gmail_send_email', [
        'to' => 'a@example.com', 'subject' => 'Report', 'body' => 'See attached',
        'attachments' => [
            ['filename' => 'report.csv', 'content' => "a,b\n1,2", 'mime_type' => 'text/csv'],
            ['filename' => 'logo.bin', 'content_base64' => base64_encode("\x00\x01")],
        ],
    ]);

    Http::assertSent(function (Request $request): bool {
        $message = decodedGmailRaw((string) $request['raw']);

        return str_contains($message, 'Content-Type: multipart/mixed; boundary=')
            && str_contains($message, 'Content-Disposition: attachment; filename="report.csv"')
            && str_contains($message, base64_encode("a,b\n1,2"))
            && str_contains($message, 'Content-Type: application/octet-stream; name="logo.bin"')
            && str_contains($message, base64_encode("\x00\x01"));
    });
});

it('refuses an attachment without a name or content', function (): void {
    Http::fake();

    runGmailNode('gmail_send_email', [
        'to' => 'a@example.com', 'subject' => 'x', 'body' => 'x', 'attachments' => [['filename' => 'empty.txt']],
    ]);
})->throws(InvalidArgumentException::class, 'filename and its content');

it('puts cc and attachments on a draft too', function (): void {
    Http::fake(['gmail.googleapis.com/*' => Http::response(['id' => 'd1'])]);

    runGmailNode('gmail_create_draft', [
        'to' => 'a@example.com', 'cc' => 'c@example.com', 'subject' => 'Draft', 'body' => 'x',
        'attachments' => [['filename' => 'n.txt', 'content' => 'note']],
    ]);

    Http::assertSent(fn (Request $request): bool => str_contains(decodedGmailRaw((string) $request['message']['raw']), "Cc: c@example.com\r\n")
        && str_contains(decodedGmailRaw((string) $request['message']['raw']), 'filename="n.txt"'));
});

it('threads a reply with the original Message-ID header, not the gmail id', function (): void {
    Http::fake([
        'gmail.googleapis.com/gmail/v1/users/me/messages/m1?*' => Http::response(['payload' => ['headers' => [
            ['name' => 'Message-ID', 'value' => '<abc@mail.example.com>'],
            ['name' => 'References', 'value' => '<first@mail.example.com>'],
        ]]]),
        'gmail.googleapis.com/*' => Http::response(['id' => 'm2', 'threadId' => 't1']),
    ]);

    runGmailNode('gmail_reply_to_message', [
        'to' => 'a@example.com', 'message_id' => 'm1', 'thread_id' => 't1', 'subject' => 'Re: Plan', 'body' => 'ok',
    ]);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'metadataHeaders=Message-ID&metadataHeaders=References'));
    Http::assertSent(function (Request $request): bool {
        if (! isset($request['raw'])) {
            return false;
        }

        $message = decodedGmailRaw((string) $request['raw']);

        return $request['threadId'] === 't1'
            && str_contains($message, "In-Reply-To: <abc@mail.example.com>\r\n")
            && str_contains($message, "References: <first@mail.example.com> <abc@mail.example.com>\r\n")
            && str_contains($message, "Subject: Re: Plan\r\n")
            && ! str_contains($message, 'Re: Re:');
    });
});

it('adds Re: to a reply subject that lacks it and still replies when the original has no Message-ID', function (): void {
    Http::fake(['gmail.googleapis.com/*' => Http::response(['id' => 'm2'])]);

    runGmailNode('gmail_reply_to_message', [
        'to' => 'a@example.com', 'message_id' => 'm1', 'thread_id' => 't1', 'subject' => 'Plan', 'body' => 'ok',
    ]);

    Http::assertSent(function (Request $request): bool {
        if (! isset($request['raw'])) {
            return false;
        }

        $message = decodedGmailRaw((string) $request['raw']);

        return str_contains($message, "Subject: Re: Plan\r\n") && ! str_contains($message, 'In-Reply-To');
    });
});

it('reads a thread', function (): void {
    Http::fake(['gmail.googleapis.com/*' => Http::response(['id' => 't1', 'messages' => [['id' => 'm1'], ['id' => 'm2']]])]);

    $output = runGmailNode('gmail_get_thread', ['thread_id' => 't1']);

    expect($output['messages'])->toHaveCount(2);
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/users/me/threads/t1'));
});

it('sends a draft by id', function (): void {
    Http::fake(['gmail.googleapis.com/*' => Http::response(['id' => 'm9', 'threadId' => 't9'])]);

    runGmailNode('gmail_send_draft', ['draft_id' => 'r-1']);

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/users/me/drafts/send') && $request['id'] === 'r-1');
});

it('creates a label with visibility settings', function (): void {
    Http::fake(['gmail.googleapis.com/*' => Http::response(['id' => 'Label_9', 'name' => 'Clients/Acme'])]);

    runGmailNode('gmail_create_label', [
        'name' => 'Clients/Acme', 'show_in_message_list' => false, 'show_in_label_list' => 'labelShowIfUnread',
    ]);

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/users/me/labels')
        && $request['name'] === 'Clients/Acme'
        && $request['messageListVisibility'] === 'hide'
        && $request['labelListVisibility'] === 'labelShowIfUnread');
});

it('returns an attachment as ordinary base64', function (): void {
    Http::fake(['gmail.googleapis.com/*' => Http::response(['size' => 3, 'data' => strtr(base64_encode("\xfb\xff\xfe"), '+/', '-_')])]);

    $output = runGmailNode('gmail_get_attachment', ['message_id' => 'm1', 'attachment_id' => 'att/1']);

    expect($output)->toBe(['size' => 3, 'content_base64' => base64_encode("\xfb\xff\xfe")]);
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/users/me/messages/m1/attachments/att%2F1'));
});

it('lists only messages in the chosen labels, repeating the label parameter as Gmail wants', function (): void {
    Http::fake(['gmail.googleapis.com/*' => Http::response(['messages' => []])]);

    runGmailNode('gmail_list_messages', [
        'query' => 'is:unread', 'label_ids' => ['INBOX', 'Label_9'], 'max_results' => 7, 'include_spam_trash' => true,
    ]);

    Http::assertSent(fn (Request $request): bool => str_ends_with(explode('?', $request->url())[0], '/users/me/messages')
        && str_contains($request->url(), 'q=is%3Aunread')
        && str_contains($request->url(), 'maxResults=7')
        && str_contains($request->url(), 'includeSpamTrash=true')
        && str_contains($request->url(), '&labelIds=INBOX&labelIds=Label_9'));
});

it('lists without label or spam parameters by default', function (): void {
    Http::fake(['gmail.googleapis.com/*' => Http::response(['messages' => []])]);

    runGmailNode('gmail_list_messages');

    Http::assertSent(fn (Request $request): bool => ! str_contains($request->url(), 'labelIds') && ! str_contains($request->url(), 'includeSpamTrash') && ! str_contains($request->url(), 'q='));
});

it('gives a new email trigger its body text and attachments, not just a snippet', function (): void {
    Http::fake(['gmail.googleapis.com/*' => Http::response([
        'id' => 'm1', 'threadId' => 't1', 'snippet' => 'Hi', 'labelIds' => ['INBOX', 'UNREAD'],
        'payload' => [
            'mimeType' => 'multipart/mixed',
            'headers' => [
                ['name' => 'From', 'value' => 'Ada <ada@example.com>'], ['name' => 'To', 'value' => 'me@example.com'], ['name' => 'Cc', 'value' => 'bob@example.com'],
                ['name' => 'Subject', 'value' => 'Invoice'], ['name' => 'Date', 'value' => 'Mon, 1 Mar 2026 10:00:00 +0000'], ['name' => 'Message-ID', 'value' => '<abc@mail>'],
            ],
            'parts' => [
                ['mimeType' => 'multipart/alternative', 'parts' => [
                    ['mimeType' => 'text/plain', 'body' => ['data' => gmailPart("Please pay नमस्ते\n")]],
                    ['mimeType' => 'text/html', 'body' => ['data' => gmailPart('<p>Please pay</p>')]],
                ]],
                ['mimeType' => 'application/pdf', 'filename' => 'invoice.pdf', 'body' => ['attachmentId' => 'att1', 'size' => 2048]],
                ['mimeType' => 'image/png', 'filename' => '', 'body' => ['data' => gmailPart('inline')]],
            ],
        ],
    ])]);

    $item = expandGmailTriggerItem(['id' => 'm1']);

    expect($item)->toMatchArray([
        'id' => 'm1', 'thread_id' => 't1', 'message_id' => '<abc@mail>', 'from' => 'Ada <ada@example.com>', 'cc' => 'bob@example.com',
        'subject' => 'Invoice', 'body_text' => "Please pay नमस्ते\n", 'body_html' => '<p>Please pay</p>', 'has_attachments' => true, 'is_unread' => true,
    ])->and($item['attachments'])->toBe([['attachment_id' => 'att1', 'filename' => 'invoice.pdf', 'mime_type' => 'application/pdf', 'size' => 2048]]);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/users/me/messages/m1?format=full'));
});

it('falls back to the html as text for an html-only email', function (): void {
    Http::fake(['gmail.googleapis.com/*' => Http::response(['id' => 'm2', 'payload' => ['mimeType' => 'text/html', 'body' => ['data' => gmailPart('<style>p{}</style><p>Fish &amp; chips</p>')]]])]);

    $item = expandGmailTriggerItem(['id' => 'm2']);

    expect($item['body_text'])->toBe('Fish & chips')->and($item['attachments'])->toBe([])->and($item['has_attachments'])->toBeFalse();
});

it('limits an enormous body', function (): void {
    Http::fake(['gmail.googleapis.com/*' => Http::response(['id' => 'm3', 'payload' => ['mimeType' => 'text/plain', 'body' => ['data' => gmailPart(str_repeat('a', 150000))]]])]);

    $item = expandGmailTriggerItem(['id' => 'm3']);

    expect(mb_strlen((string) $item['body_text']))->toBe(100000);
});

it('lists messages with attachments by adding has:attachment to the search', function (): void {
    Http::fake(['gmail.googleapis.com/*' => Http::response(['messages' => []])]);

    runGmailNode('gmail_list_messages_with_attachments', ['query' => 'from:billing@example.com']);
    runGmailNode('gmail_list_messages_with_attachments');

    $node = resolve(NodeRegistry::class)->resolve('gmail_list_messages_with_attachments');
    assert($node instanceof SupportsTriggerMode);

    Http::assertSent(fn (Request $request): bool => str_contains(urldecode($request->url()), 'q=has:attachment from:billing@example.com'));
    Http::assertSent(fn (Request $request): bool => str_contains(urldecode($request->url()), 'q=has:attachment') && ! str_contains($request->url(), 'from'));
    expect($node->triggerName())->toBe('Gmail: New email with attachment');
});
