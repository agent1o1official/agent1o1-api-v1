<?php

declare(strict_types=1);

use App\Data\Channels\Button;
use App\Data\Channels\OutgoingMessage;
use App\Enums\Channels\ChannelMessageStatus;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelConversation;
use App\Models\Channels\ChannelIdentity;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\ChannelDestinations;
use App\Services\Channels\ChannelOutbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\Fakes\FakeChannelDestination;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    config()->set('channels.email', ['inbound_domain' => 'in.example.test', 'inbound_token' => 'mail-token']);
    $this->destination = new FakeChannelDestination;
    resolve(ChannelDestinations::class)->register($this->destination);
    $this->workspace = Workspace::factory()->create();
    $this->base = "/api/v1/workspaces/{$this->workspace->id}/channels";
    Passport::actingAs($this->workspace->owner);
});

it('gives an email account its own address, reads replies without the quoted thread, and answers in the thread', function (): void {
    $this->postJson("{$this->base}/accounts", ['kind' => 'email', 'destination' => 'fake_destination', 'credentials' => ['local_part' => 'support']])->assertCreated()
        ->assertJsonPath('data.account.external_id', 'support@in.example.test');
    $url = route('hooks.channels.platform', ['kind' => 'email']);
    $mail = [
        'FromFull' => ['Email' => 'Sam@Example.com', 'Name' => 'Sam'],
        'ToFull' => [['Email' => 'support@in.example.test']],
        'Subject' => 'Order 42',
        'TextBody' => "Where is it?\n\n> quoted history",
        'StrippedTextReply' => 'Where is it?',
        'MessageID' => 'm-1',
        'Headers' => [['Name' => 'Received-SPF', 'Value' => 'Pass (sender SPF authorized) identity=mailfrom; envelope-from=sam@example.com;'], ['Name' => 'Message-ID', 'Value' => '<m-1@mail.example.com>']],
    ];

    $this->postJson("{$url}?token=wrong", $mail)->assertUnauthorized();
    $this->postJson("{$url}?token=mail-token", $mail)->assertOk();
    $this->postJson("{$url}?token=mail-token", [...$mail, 'MessageID' => 'm-2', 'ToFull' => [['Email' => 'nobody@in.example.test']]])->assertOk();

    $this->postJson("{$url}?token=mail-token", [...$mail, 'MessageID' => 'm-3', 'StrippedTextReply' => 'Refund me', 'Headers' => [['Name' => 'Received-SPF', 'Value' => 'Pass envelope-from=me@evil.test;']]])->assertOk();

    $conversation = ChannelConversation::query()->sole();
    expect(array_column($this->destination->received, 'text'))->toBe(["Subject: Order 42\n\nWhere is it?"])
        ->and($conversation->thread_key)->toBe('sam@example.com')
        ->and($conversation->identity->email)->toBe('sam@example.com');

    $sent = [];
    Event::listen(MessageSent::class, function (MessageSent $event) use (&$sent): void {
        $sent[] = $event->message;
    });
    $logged = resolve(ChannelOutbox::class)->send($conversation, new OutgoingMessage('On its way.', [new Button('track', 'Track it')]));

    expect($logged->refresh()->status)->toBe(ChannelMessageStatus::Sent)
        ->and($sent[0]->getSubject())->toBe('Re: Order 42')
        ->and($sent[0]->getHeaders()->get('In-Reply-To')->getBodyAsString())->toBe('<m-1@mail.example.com>')
        ->and($sent[0]->getTextBody())->toContain('- Track it')
        ->and($sent[0]->getFrom()[0]->getAddress())->toBe('support@in.example.test');
});

it('takes mail to the shared address from a member\'s account email into their workspace, and threads replies back there', function (): void {
    config()->set('channels.email', [...config()->array('channels.email'), 'platform_address' => 'orb', 'platform_aliases' => ['hi'], 'platform_name' => 'Orb', 'platform_destination' => 'fake_destination']);
    $owner = $this->workspace->owner;
    $owner->forceFill(['email' => 'owner@example.com', 'email_verified_at' => now(), 'current_workspace_id' => $this->workspace->id])->save();
    $url = route('hooks.channels.platform', ['kind' => 'email']).'?token=mail-token';
    $mail = fn (string $from, string $to, string $id): array => [
        'FromFull' => ['Email' => $from],
        'ToFull' => [['Email' => $to]],
        'Subject' => 'Hello',
        'StrippedTextReply' => "Note {$id}",
        'MessageID' => $id,
        'Headers' => [['Name' => 'Received-SPF', 'Value' => "Pass envelope-from={$from};"]],
    ];

    $this->postJson($url, $mail('stranger@example.com', 'orb@in.example.test', 'm-1'))->assertOk();
    expect(ChannelAccount::query()->count())->toBe(0);

    $this->postJson($url, $mail('owner@example.com', 'HI@in.example.test', 'm-2'))->assertOk();
    $account = ChannelAccount::query()->sole();
    expect($account->workspace_id)->toBe($this->workspace->id)
        ->and($account->external_id)->toStartWith('orb+')
        ->and(array_column($this->destination->received, 'text'))->toBe(["Subject: Hello\n\nNote m-2"])
        ->and(ChannelConversation::query()->sole()->identity->user_id)->toBe($owner->id);

    $this->postJson($url, $mail('owner@example.com', (string) $account->external_id, 'm-3'))->assertOk();
    expect(ChannelAccount::query()->count())->toBe(1)->and($this->destination->received)->toHaveCount(2);
});

it('puts the subject before the body of a mail that starts a thread, but not of a reply', function (): void {
    $this->postJson("{$this->base}/accounts", ['kind' => 'email', 'destination' => 'fake_destination', 'credentials' => ['local_part' => 'support']])->assertCreated();
    $url = route('hooks.channels.platform', ['kind' => 'email']).'?token=mail-token';
    $spf = ['Name' => 'Received-SPF', 'Value' => 'Pass envelope-from=sam@example.com;'];
    $mail = ['FromFull' => ['Email' => 'sam@example.com'], 'ToFull' => [['Email' => 'support@in.example.test']]];

    $this->postJson($url, [...$mail, 'Subject' => 'Can you send the Q3 numbers?', 'MessageID' => 'm-1', 'Headers' => [$spf]])->assertOk();
    $this->postJson($url, [...$mail, 'Subject' => 'Re: Can you send the Q3 numbers?', 'StrippedTextReply' => 'And Q2?', 'MessageID' => 'm-2', 'Headers' => [$spf, ['Name' => 'In-Reply-To', 'Value' => '<reply-1@in.example.test>']]])->assertOk();

    expect(array_column($this->destination->received, 'text'))->toBe(['Subject: Can you send the Q3 numbers?', 'And Q2?']);
});

it('links a member whose mail holds a link code, with a subject on top or in the subject itself', function (string $subject, string $body): void {
    $this->postJson("{$this->base}/accounts", ['kind' => 'email', 'destination' => 'fake_destination', 'credentials' => ['local_part' => 'support']])->assertCreated();
    $code = $this->postJson("{$this->base}/link-code")->assertOk()->json('data.code');

    $this->postJson(route('hooks.channels.platform', ['kind' => 'email']).'?token=mail-token', [
        'FromFull' => ['Email' => 'sam@example.com'],
        'ToFull' => [['Email' => 'support@in.example.test']],
        'Subject' => str_replace('CODE', $code, $subject),
        'TextBody' => str_replace('CODE', $code, $body),
        'MessageID' => 'm-1',
        'Headers' => [['Name' => 'Received-SPF', 'Value' => 'Pass envelope-from=sam@example.com;']],
    ])->assertOk();

    expect(ChannelIdentity::query()->sole()->user_id)->toBe($this->workspace->owner_id)
        ->and($this->destination->received)->toBe([]);
})->with([
    'under a subject' => ['Linking my address', 'link CODE'],
    'in the subject' => ['link CODE', ''],
]);

it('cuts a very long email body to the most characters one email may bring in', function (): void {
    config()->set('channels.email.max_body_chars', 50);
    $this->postJson("{$this->base}/accounts", ['kind' => 'email', 'destination' => 'fake_destination', 'credentials' => ['local_part' => 'support']])->assertCreated();

    $this->postJson(route('hooks.channels.platform', ['kind' => 'email']).'?token=mail-token', [
        'FromFull' => ['Email' => 'sam@example.com'],
        'ToFull' => [['Email' => 'support@in.example.test']],
        'TextBody' => str_repeat('a', 500),
        'MessageID' => 'm-long',
        'Headers' => [['Name' => 'Received-SPF', 'Value' => 'Pass envelope-from=sam@example.com;']],
    ])->assertOk();

    $text = $this->destination->received[0]['text'];
    expect(mb_strlen($text))->toBe(50)->and($text)->toEndWith('…');
});

it('connects a Twilio number, reads signed texts, and replies from the same number', function (): void {
    $sid = 'AC'.str_repeat('a', 32);
    Http::fake([
        "api.twilio.com/2010-04-01/Accounts/{$sid}/IncomingPhoneNumbers.json*" => Http::response(['incoming_phone_numbers' => [['sid' => 'PN1']]]),
        "api.twilio.com/2010-04-01/Accounts/{$sid}/IncomingPhoneNumbers/PN1.json" => Http::response(['sid' => 'PN1']),
        "api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json" => Http::response(['sid' => 'SM9']),
    ]);

    $this->postJson("{$this->base}/accounts", ['kind' => 'sms', 'destination' => 'fake_destination', 'credentials' => ['account_sid' => $sid, 'auth_token' => str_repeat('t', 32), 'phone_number' => '+15550100']])->assertCreated()
        ->assertJsonPath('data.account.external_id', '+15550100');
    $account = ChannelAccount::query()->sole();
    $url = route('hooks.channels', ['account' => $account->id, 'secret' => $account->webhook_secret]);
    Http::assertSent(fn (HttpRequest $request): bool => str_ends_with($request->url(), 'PN1.json') && $request['SmsUrl'] === $url);

    $fields = ['Body' => 'Is the store open?', 'From' => '+15550123', 'MessageSid' => 'SM1'];
    ksort($fields);
    $signature = base64_encode(hash_hmac('sha1', $url.implode('', array_map(fn (string $key, string $value): string => $key.$value, array_keys($fields), $fields)), str_repeat('t', 32), true));

    $this->post($url, $fields, ['X-Twilio-Signature' => 'forged'])->assertUnauthorized();
    $this->post($url, $fields, ['X-Twilio-Signature' => $signature])->assertOk()->assertHeader('Content-Type', 'text/xml; charset=utf-8');

    $conversation = ChannelConversation::query()->sole();
    expect(array_column($this->destination->received, 'text'))->toBe(['Is the store open?'])->and($conversation->identity->phone)->toBe('+15550123');

    $logged = resolve(ChannelOutbox::class)->send($conversation, new OutgoingMessage('Yes, until 6.', [new Button('hours', 'Hours')]));
    expect($logged->refresh()->external_message_id)->toBe('SM9');
    Http::assertSent(fn (HttpRequest $request): bool => str_ends_with($request->url(), 'Messages.json') && $request['To'] === '+15550123' && $request['From'] === '+15550100' && str_contains($request['Body'], 'Reply: Hours'));
});

it('says a number could not be texted when Twilio refuses it or can\'t be reached', function (bool $reachable): void {
    Http::fake(['api.twilio.com/*' => $reachable ? Http::response(['message' => 'Invalid number'], 400) : Http::failedConnection()]);
    $account = ChannelAccount::query()->create(['workspace_id' => $this->workspace->id, 'kind' => 'sms', 'name' => 'Text line', 'credentials' => ['account_sid' => 'AC'.str_repeat('1', 32), 'auth_token' => str_repeat('t', 32), 'phone_number' => '+15005550006'], 'webhook_secret' => 'x']);
    $account->forceFill(['external_id' => '+15005550006'])->save();

    $this->postJson("{$this->base}/phone-link", ['phone' => '+14155550123'])->assertUnprocessable()->assertJsonPath('message', "We couldn't text that number. Check it and try again.");
})->with(['refused' => true, 'unreachable' => false]);

it('refuses an account the platform\'s shared address', function (): void {
    config()->set('channels.email', [...config()->array('channels.email'), 'platform_address' => 'orb', 'platform_aliases' => ['hi']]);

    foreach (['orb', 'hi'] as $local) {
        $this->postJson("{$this->base}/accounts", ['kind' => 'email', 'credentials' => ['local_part' => $local]])->assertUnprocessable();
    }

    expect(ChannelAccount::query()->count())->toBe(0);
});

it('never answers mail a machine sent', function (): void {
    $this->postJson("{$this->base}/accounts", ['kind' => 'email', 'destination' => 'fake_destination', 'credentials' => ['local_part' => 'support']])->assertCreated();
    $url = route('hooks.channels.platform', ['kind' => 'email']).'?token=mail-token';
    $spf = ['Name' => 'Received-SPF', 'Value' => 'Pass envelope-from=sam@example.com;'];
    $mail = ['FromFull' => ['Email' => 'sam@example.com'], 'ToFull' => [['Email' => 'support@in.example.test']], 'TextBody' => 'I am away.'];

    $this->postJson($url, [...$mail, 'MessageID' => 'm-1', 'Headers' => [$spf, ['Name' => 'Auto-Submitted', 'Value' => 'auto-replied']]])->assertOk();
    $this->postJson($url, [...$mail, 'MessageID' => 'm-2', 'Headers' => [$spf, ['Name' => 'Precedence', 'Value' => 'bulk']]])->assertOk();

    expect($this->destination->received)->toBe([]);
});

it('checks a Twilio signature over the fields as posted, spaces and all', function (): void {
    $account = ChannelAccount::query()->create(['workspace_id' => $this->workspace->id, 'kind' => 'sms', 'name' => 'Text line', 'external_id' => '+15550100', 'destination' => 'fake_destination', 'credentials' => ['account_sid' => 'AC'.str_repeat('a', 32), 'auth_token' => str_repeat('t', 32), 'phone_number' => '+15550100'], 'webhook_secret' => str_repeat('w', 64)]);
    $url = route('hooks.channels', ['account' => $account->id, 'secret' => $account->webhook_secret]);
    $fields = ['Body' => 'Hello there ', 'From' => '+15550123', 'MessageSid' => 'SM1'];
    $signature = base64_encode(hash_hmac('sha1', $url.'BodyHello there From+15550123MessageSidSM1', str_repeat('t', 32), true));

    $this->call('POST', $url, $fields, [], [], ['CONTENT_TYPE' => 'application/x-www-form-urlencoded', 'HTTP_X_TWILIO_SIGNATURE' => $signature], http_build_query($fields))->assertOk();

    expect(array_column($this->destination->received, 'text'))->toBe(['Hello there']);
});
