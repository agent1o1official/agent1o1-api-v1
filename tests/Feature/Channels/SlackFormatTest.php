<?php

declare(strict_types=1);

use App\Data\Channels\OutgoingMessage;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelConversation;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\Drivers\SlackDriver;
use App\Services\Channels\Slack\SlackFormat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('turns a reply\'s Markdown into Slack markup', function (): void {
    $markdown = "# Q3\n**Revenue** is *up*, ~~down~~ [docs](https://example.test/a_b?c=1&d=2)\n- one\n* two\n> quoted";

    expect(SlackFormat::mrkdwn($markdown))->toBe("*Q3*\n*Revenue* is _up_, ~down~ <https://example.test/a_b?c=1&amp;d=2|docs>\n- one\n• two\n&gt; quoted")
        ->and(SlackFormat::mrkdwn('**See [the plan](https://example.test)**'))->toBe('*See <https://example.test|the plan>*');
});

it('leaves code as written, and lone asterisks and underscores alone', function (): void {
    expect(SlackFormat::mrkdwn("Run `a **b** <c>`:\n```php\necho '**hi**';\n```"))->toBe("Run `a **b** &lt;c&gt;`:\n```\necho '**hi**';\n```")
        ->and(SlackFormat::mrkdwn('snake_case_name and 2 * 3 * 4'))->toBe('snake_case_name and 2 * 3 * 4')
        ->and(SlackFormat::mrkdwn('[`run()`](https://example.test)'))->toBe('<https://example.test|`run()`>');
});

it('keeps a mention of one person and Slack\'s own links, but never pings a channel', function (): void {
    expect(SlackFormat::mrkdwn('Hi <@U123>, see <https://example.test|this>'))->toBe('Hi <@U123>, see <https://example.test|this>')
        ->and(SlackFormat::mrkdwn('<!channel> <!subteam^S1> & more'))->toBe('&lt;!channel&gt; &lt;!subteam^S1&gt; &amp; more');
});

it('formats messages as they are posted and changed', function (): void {
    Http::fake(['slack.com/api/*' => Http::response(['ok' => true, 'ts' => '1.0'])]);
    $workspace = Workspace::factory()->create();
    $account = ChannelAccount::query()->create(['workspace_id' => $workspace->id, 'kind' => 'slack', 'name' => 'Acme', 'external_id' => 'T1', 'webhook_secret' => str_repeat('a', 64), 'credentials' => ['bot_token' => 'xoxb-1']]);
    $conversation = ChannelConversation::query()->create(['workspace_id' => $workspace->id, 'account_id' => $account->id, 'thread_key' => 'D1', 'context' => ['channel' => 'D1']]);
    $driver = resolve(SlackDriver::class);

    $driver->send($conversation, new OutgoingMessage('**Done**'));
    $driver->edit($conversation, '1.0', '**Really done**');

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), 'chat.postMessage') && $request['text'] === '*Done*');
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), 'chat.update') && $request['text'] === '*Really done*');
});
