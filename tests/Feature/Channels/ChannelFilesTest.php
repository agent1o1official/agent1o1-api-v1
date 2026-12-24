<?php

declare(strict_types=1);

use App\Contracts\Channels\DownloadsFiles;
use App\Data\Channels\ChannelFile;
use App\Data\Channels\OutgoingMessage;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelConversation;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\ChannelManager;
use App\Services\Channels\Drivers\EmailDriver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->read = function (string $kind, array $credentials, array $body, callable $headers): array {
        $account = ChannelAccount::query()->create(['workspace_id' => Workspace::factory()->create()->id, 'kind' => $kind, 'name' => 'A', 'external_id' => 'N1', 'webhook_secret' => 'sec', 'credentials' => $credentials]);
        $json = (string) json_encode($body);
        $server = ['CONTENT_TYPE' => 'application/json'];

        foreach ($headers($json) as $name => $value) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
        }

        $driver = resolve(ChannelManager::class)->for($account->kind);
        $message = $driver->parse(Request::create('https://app.test/hook', 'POST', [], [], [], $server, $json), $account)[0];

        return [$driver, $account, $message];
    };
});

it('reads and fetches the files Telegram, WhatsApp, Slack, Discord and Teams messages carry', function (string $kind, array $credentials, array $body, string $name, array $fakes, ?string $sentTo, ?string $token): void {
    Http::fake($fakes);
    Cache::put('channels:teams:bot-token', 'bot-token', 60);
    [$driver, $account, $message] = ($this->read)($kind, $credentials, $body, fn (string $json): array => [
        'X-Telegram-Bot-Api-Secret-Token' => 'sec',
        'X-Hub-Signature-256' => 'sha256='.hash_hmac('sha256', $json, 'app-secret'),
        'X-Slack-Request-Timestamp' => (string) time(),
        'X-Slack-Signature' => 'v0='.hash_hmac('sha256', 'v0:'.time().":{$json}", 'slack-secret'),
    ]);

    expect($message->files)->toHaveCount(1)->and($message->files[0]->name)->toBe($name)->and($driver)->toBeInstanceOf(DownloadsFiles::class)
        ->and($driver->download($account, $message->files[0]))->toBe('BYTES');
    Http::assertSent(fn (HttpRequest $request): bool => str_contains($request->url(), (string) $sentTo) && ($token === null ? ! $request->hasHeader('Authorization') : $request->hasHeader('Authorization', $token)));
})->with([
    'a Telegram photo' => ['telegram', ['token' => 't0k'], ['update_id' => 1, 'message' => ['message_id' => 2, 'chat' => ['id' => 5, 'type' => 'private'], 'from' => ['id' => 5], 'photo' => [['file_id' => 'small'], ['file_id' => 'big']]]], 'photo.jpg', ['api.telegram.org/bott0k/getFile' => ['ok' => true, 'result' => ['file_path' => 'photos/1.jpg']], 'api.telegram.org/file/*' => 'BYTES'], '/file/bott0k/photos/1.jpg', null],
    'a WhatsApp document' => ['whatsapp', ['app_secret' => 'app-secret', 'access_token' => 'wa', 'phone_number_id' => 'N1'], ['entry' => [['changes' => [['value' => ['metadata' => ['phone_number_id' => 'N1'], 'messages' => [['from' => '1', 'id' => 'w', 'type' => 'document', 'document' => ['id' => '9', 'filename' => 'bill.pdf', 'caption' => 'See']]]]]]]]], 'bill.pdf', ['graph.facebook.com/v21.0/9' => ['url' => 'https://lookaside.fbsbx.com/x'], 'lookaside.fbsbx.com/*' => 'BYTES'], 'lookaside.fbsbx.com', 'Bearer wa'],
    'a Slack file' => ['slack', ['signing_secret' => 'slack-secret', 'bot_token' => 'xoxb'], ['type' => 'event_callback', 'event_id' => 'E', 'event' => ['type' => 'message', 'subtype' => 'file_share', 'channel_type' => 'im', 'channel' => 'D1', 'user' => 'U', 'ts' => '1.1', 'files' => [['url_private_download' => 'https://files.slack.com/f/a.png', 'name' => 'a.png']]]], 'a.png', ['files.slack.com/*' => 'BYTES'], 'files.slack.com', 'Bearer xoxb'],
    'a Discord attachment' => ['discord', [], ['type' => 2, 'id' => 'i', 'channel_id' => 'c', 'member' => ['user' => ['id' => 'u']], 'data' => ['name' => 'ask', 'options' => [['name' => 'file', 'value' => '77'], ['name' => 'question', 'value' => 'What is it?']], 'resolved' => ['attachments' => ['77' => ['url' => 'https://cdn.discordapp.com/a/b.png', 'filename' => 'b.png']]]]], 'b.png', ['cdn.discordapp.com/*' => 'BYTES'], 'cdn.discordapp.com', null],
    'a Teams image' => ['teams', [], ['type' => 'message', 'id' => 'm', 'from' => ['id' => 'u'], 'conversation' => ['id' => 'c'], 'serviceUrl' => 'https://smba.trafficmanager.net/emea/', 'attachments' => [['contentType' => 'text/html', 'content' => '<p></p>'], ['contentType' => 'image/png', 'contentUrl' => 'https://smba.trafficmanager.net/emea/v3/attachments/1']]], 'image.png', ['smba.trafficmanager.net/*' => 'BYTES'], 'smba.trafficmanager.net', 'Bearer bot-token'],
]);

it('never sends a channel\'s token anywhere but to that service', function (string $kind, string $address): void {
    Http::fake(['graph.facebook.com/*' => ['url' => $address], '*' => 'BYTES']);
    $account = new ChannelAccount(['kind' => $kind, 'credentials' => ['bot_token' => 'x', 'access_token' => 'x', 'account_sid' => 'x', 'auth_token' => 'x']]);

    expect(fn () => resolve(ChannelManager::class)->for($account->kind)->download($account, new ChannelFile($address, 'f')))->toThrow(RuntimeException::class);
    Http::assertNotSent(fn (HttpRequest $request): bool => parse_url($request->url(), PHP_URL_HOST) === 'evil.test');
})->with([['slack', 'https://evil.test/f'], ['whatsapp', 'https://evil.test/fbsbx.com'], ['sms', 'https://evil.test/f'], ['discord', 'https://evil.test/f']]);

it('takes email attachments with their content, leaving out pictures shown in the text', function (): void {
    $account = new ChannelAccount(['kind' => 'email', 'external_id' => 'in@x.test']);
    $request = Request::create('/hook', 'POST', ['FromFull' => ['Email' => 'sam@example.com'], 'TextBody' => '', 'MessageID' => 'm', 'Headers' => [['Name' => 'Received-SPF', 'Value' => 'Pass (sender SPF authorized) identity=mailfrom; envelope-from=sam@example.com;']], 'Attachments' => [
        ['Name' => 'bill.pdf', 'Content' => base64_encode('%PDF-1'), 'ContentType' => 'application/pdf', 'ContentLength' => 6],
        ['Name' => 'logo.png', 'Content' => base64_encode('x'), 'ContentID' => 'cid:logo'],
    ]]);
    $files = resolve(EmailDriver::class)->parse($request, $account)[0]->files;

    expect($files)->toHaveCount(1)->and($files[0]->name)->toBe('bill.pdf')->and($files[0]->content)->toBe('%PDF-1');
});

it('replies by email in the same thread, carrying the earlier references on', function (): void {
    config()->set(['mail.default' => 'array', 'channels.email.inbound_domain' => 'in.example.com']);
    $account = new ChannelAccount(['kind' => 'email', 'external_id' => 'in@x.test', 'name' => 'Helper']);
    $request = Request::create('/hook', 'POST', ['FromFull' => ['Email' => 'sam@example.com'], 'Subject' => 'Invoice', 'TextBody' => 'Hi', 'MessageID' => 'm', 'Headers' => [
        ['Name' => 'Received-SPF', 'Value' => 'Pass (sender SPF authorized) identity=mailfrom; envelope-from=sam@example.com;'],
        ['Name' => 'Message-ID', 'Value' => '<two@example.com>'],
        ['Name' => 'References', 'Value' => '<one@example.com>'],
    ]]);
    $conversation = new ChannelConversation(['context' => resolve(EmailDriver::class)->parse($request, $account)[0]->context]);
    $conversation->setRelation('account', $account);

    resolve(EmailDriver::class)->send($conversation, new OutgoingMessage('Thanks'));

    $headers = resolve('mailer')->getSymfonyTransport()->messages()->first()->getOriginalMessage()->getHeaders();
    expect($headers->get('In-Reply-To')?->getBodyAsString())->toBe('<two@example.com>')
        ->and($headers->get('References')?->getBodyAsString())->toBe('<one@example.com> <two@example.com>');
});
