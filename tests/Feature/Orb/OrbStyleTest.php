<?php

declare(strict_types=1);

use App\Ai\Agents\Orb\StyleLearnerAgent;
use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Ai\Tools\Orb\UpdateStyleTool;
use App\Models\Ai\ModelCatalog;
use App\Models\Auth\User;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelIdentity;
use App\Models\Channels\ChannelMessage;
use App\Models\Orb\Message;
use App\Models\Orb\StyleRevision;
use App\Models\Runtime\Session;
use App\Models\Workspaces\Workspace;
use App\Services\Orb\Capabilities\OrbToolbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Tools\Request;
use Laravel\Ai\Transcription;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.pricing.price_enforcement', 'off');
    $model = ModelCatalog::query()->create(['slug' => 'personal-assistant', 'display_name' => 'Default', 'brand' => 'anthropic', 'is_active' => true, 'is_internal' => true]);
    $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
    $this->workspace = Workspace::factory()->create();
    $this->base = "/api/v1/workspaces/{$this->workspace->id}";
    Passport::actingAs($this->workspace->owner);
});

/** Have Orb answer a message, getting its reply. */
function orbReply(object $test, string $text, string $reply): Message
{
    RuntimeAgent::fake([$reply]);
    $test->postJson("{$test->base}/orb/messages", ['text' => $text])->assertCreated();

    return Message::query()->where('role', 'orb')->latest()->latest('id')->firstOrFail();
}

it('keeps versions of the member’s style, follows the newest and brings back an earlier one', function (): void {
    $this->putJson("{$this->base}/orb/styles/tone", ['notes' => 'Short sentences. No emojis.'])->assertOk()->assertJsonPath('data.style.version', 1);
    $this->putJson("{$this->base}/orb/styles/tone", ['notes' => 'Chatty.'])->assertOk()->assertJsonPath('data.style.version', 2);
    $this->putJson("{$this->base}/orb/styles/colour", ['notes' => 'x'])->assertNotFound();

    $first = StyleRevision::query()->where('version', 1)->sole();
    $this->postJson("{$this->base}/orb/styles/tone/revisions/{$first->id}/restore")->assertOk()->assertJsonPath('data.style.version', 3)->assertJsonPath('data.style.notes', 'Short sentences. No emojis.');
    $this->postJson("{$this->base}/orb/styles/design/revisions/{$first->id}/restore")->assertNotFound();

    orbReply($this, 'Hi', 'Hello.');
    RuntimeAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->agent->instructions(), "How they like things written:\nShort sentences. No emojis.") && ! str_contains($prompt->agent->instructions(), 'Chatty'));
});

it('learns style from a comment only once the member agreed, and never from a bare rating', function (): void {
    StyleLearnerAgent::fake([['change' => true, 'kind' => 'tone', 'notes' => 'Keep replies under three sentences.', 'reason' => 'They want shorter replies.']]);
    $reply = orbReply($this, 'Explain it', 'A very long answer.');

    $this->postJson("{$this->base}/orb/messages/{$reply->id}/feedback", ['rating' => 'down', 'comment' => 'Too long'])->assertOk()->assertJsonPath('data.feedback.status', 'kept');
    $this->patchJson("{$this->base}/orb/settings/privacy", ['style_learning' => true])->assertOk();
    $this->postJson("{$this->base}/orb/messages/{$reply->id}/feedback", ['rating' => 'up'])->assertOk()->assertJsonPath('data.feedback.status', 'kept');
    expect(StyleRevision::query()->count())->toBe(0);

    $this->postJson("{$this->base}/orb/messages/{$reply->id}/feedback", ['rating' => 'down', 'comment' => 'Too long'])->assertOk()->assertJsonPath('data.feedback.status', 'applied')->assertJsonPath('data.feedback.applied_change.kind', 'tone');
    expect(StyleRevision::query()->sole()->notes)->toBe('Keep replies under three sentences.');

    $mine = Message::query()->where('role', 'user')->firstOrFail();
    $this->postJson("{$this->base}/orb/messages/{$mine->id}/feedback", ['rating' => 'up'])->assertNotFound();
    $this->deleteJson("{$this->base}/orb/messages/{$reply->id}/feedback")->assertNoContent();
});

it('turns a voice note into text', function (): void {
    config()->set('ai.default_for_transcription', 'openai');
    config()->set('ai.providers.openai', ['driver' => 'openai', 'key' => 'platform-openai']);
    Transcription::fake(['Book a table for two.']);

    $this->postJson("{$this->base}/orb/transcriptions", ['audio' => UploadedFile::fake()->create('note.pdf', 10, 'application/pdf')])->assertUnprocessable();
    $this->post("{$this->base}/orb/transcriptions", ['audio' => UploadedFile::fake()->createWithContent('note.mp3', "ID3\x03".str_repeat('a', 400))], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.text', 'Book a table for two.');

    config()->set('orb.voice', false);
    $this->post("{$this->base}/orb/transcriptions", ['audio' => UploadedFile::fake()->createWithContent('note.mp3', "ID3\x03".str_repeat('a', 400))], ['Accept' => 'application/json'])->assertForbidden();
});

it('links the member’s number with a texted code that no message log shows', function (): void {
    Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM1'])]);
    $this->postJson("{$this->base}/channels/phone-link", ['phone' => '+14155550123'])->assertUnprocessable();

    $account = ChannelAccount::query()->create(['workspace_id' => $this->workspace->id, 'kind' => 'sms', 'name' => 'Text line', 'credentials' => ['account_sid' => 'AC'.str_repeat('1', 32), 'auth_token' => str_repeat('t', 32), 'phone_number' => '+15005550006'], 'webhook_secret' => 'x']);
    $account->forceFill(['external_id' => '+15005550006'])->save();
    $this->postJson("{$this->base}/channels/phone-link", ['phone' => '12345'])->assertUnprocessable();
    $this->postJson("{$this->base}/channels/phone-link", ['phone' => '+1 (415) 555-0123'])->assertOk();
    $this->postJson("{$this->base}/channels/phone-link", ['phone' => '+14155550123'])->assertUnprocessable();

    $code = null;
    Http::assertSent(function (HttpRequest $request) use (&$code): bool {
        preg_match('/code is (\d{6})/', (string) $request['Body'], $match);
        $code = $match[1] ?? null;

        return $request['To'] === '+14155550123' && $code !== null;
    });
    expect(ChannelMessage::query()->count())->toBe(0);

    $this->postJson("{$this->base}/channels/phone-link/confirm", ['code' => '000000'])->assertUnprocessable();
    $this->postJson("{$this->base}/channels/phone-link/confirm", ['code' => $code])->assertOk()->assertJsonPath('data.identity.kind', 'sms');
    expect(ChannelIdentity::query()->sole()->user_id)->toBe($this->workspace->owner_id);
    $this->postJson("{$this->base}/channels/phone-link/confirm", ['code' => $code])->assertUnprocessable();

    $teammate = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $teammate->id, 'role' => 'member']);
    Passport::actingAs($teammate);
    $this->postJson("{$this->base}/channels/phone-link", ['phone' => '+14155550123'])->assertUnprocessable();
});

it('saves a preference the member states in chat as their style, which they can undo', function (): void {
    $session = Session::query()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->workspace->owner_id, 'host' => 'orb']);
    $tool = new UpdateStyleTool($session);

    expect($tool->handle(new Request(['kind' => 'colour', 'notes' => 'x'])))->toBe('Unknown style. Use "tone" or "design".')
        ->and($tool->handle(new Request(['kind' => 'tone', 'notes' => '- Keep it short.', 'reason' => 'They said: keep it shorter'])))->toBe('Saved their tone preferences (version 1).');

    $revision = StyleRevision::query()->sole();
    expect($revision->notes)->toBe('- Keep it short.')->and($revision->source->value)->toBe('member');
    $this->getJson("{$this->base}/orb/styles")->assertOk()->assertJsonFragment(['notes' => '- Keep it short.']);
    $turn = $session->turns()->create(['user_message_id' => $session->messages()->create(['role' => 'user', 'content' => 'Keep it shorter from now on'])->id, 'status' => 'completed']);
    expect(collect(resolve(OrbToolbox::class)->tools($turn))->contains(fn (object $tool): bool => $tool instanceof UpdateStyleTool))->toBeTrue();
});
