<?php

declare(strict_types=1);

use App\Data\Channels\OutgoingMessage;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelConversation;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\Drivers\TelegramDriver;
use App\Services\Channels\Telegram\TelegramFormat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('turns a reply\'s Markdown into Telegram HTML', function (): void {
    $markdown = "# Q3\n**Revenue** is *up*, ~~down~~ [docs](https://example.test/a_b)\n- one\n> quoted";

    expect(TelegramFormat::html($markdown))->toBe("<b>Q3</b>\n<b>Revenue</b> is <i>up</i>, <s>down</s> <a href=\"https://example.test/a_b\">docs</a>\n• one\n<blockquote>quoted</blockquote>");
});

it('escapes everything written, leaves code as written, and leaves underscores and lone asterisks alone', function (): void {
    expect(TelegramFormat::html('<b>hi</b> & <script>'))->toBe('&lt;b&gt;hi&lt;/b&gt; &amp; &lt;script&gt;')
        ->and(TelegramFormat::html("Run `a **b** <c>`:\n```php\necho '<hi>';\n```"))->toBe("Run <code>a **b** &lt;c&gt;</code>:\n<pre><code class=\"language-php\">echo '&lt;hi&gt;';</code></pre>")
        ->and(TelegramFormat::html('snake_case_name and 2 * 3 * 4'))->toBe('snake_case_name and 2 * 3 * 4');
});

it('sends replies as HTML, and as written when Telegram cannot read the HTML', function (): void {
    Http::fake(['api.telegram.org/botbot-token/sendMessage' => Http::sequence()
        ->push(['ok' => true, 'result' => ['message_id' => 1]])
        ->push(['ok' => false, 'description' => "Bad Request: can't parse entities: unexpected end tag"], 400)
        ->push(['ok' => true, 'result' => ['message_id' => 2]]),
    ]);
    $workspace = Workspace::factory()->create();
    $account = ChannelAccount::query()->create(['workspace_id' => $workspace->id, 'kind' => 'telegram', 'name' => '@shop_bot', 'external_id' => '1', 'webhook_secret' => str_repeat('a', 64), 'credentials' => ['token' => 'bot-token']]);
    $conversation = ChannelConversation::query()->create(['workspace_id' => $workspace->id, 'account_id' => $account->id, 'thread_key' => '9', 'context' => ['chat_id' => '9']]);
    $driver = resolve(TelegramDriver::class);

    expect($driver->send($conversation, new OutgoingMessage('**Done**')))->toBe('1')
        ->and($driver->send($conversation, new OutgoingMessage('***both***')))->toBe('2');

    $sent = Http::recorded()->map(fn (array $pair): Request => $pair[0]);
    expect($sent[0]['text'])->toBe('<b>Done</b>')->and($sent[0]['parse_mode'])->toBe('HTML')
        ->and($sent[2]['text'])->toBe('***both***')->and(isset($sent[2]['parse_mode']))->toBeFalse();
});
