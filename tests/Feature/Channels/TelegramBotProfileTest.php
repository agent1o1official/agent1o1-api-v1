<?php

declare(strict_types=1);

use App\Models\Agents\Agent;
use App\Models\Ai\ModelCatalog;
use App\Models\Channels\ChannelAccount;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->token = '123456:'.str_repeat('A', 35);
    Http::fake([
        "api.telegram.org/bot{$this->token}/getMe" => Http::response(['ok' => true, 'result' => ['id' => 777, 'username' => 'shop_bot']]),
        "api.telegram.org/bot{$this->token}/*" => Http::response(['ok' => true, 'result' => true]),
    ]);
    ModelCatalog::query()->create(['slug' => 'personal-assistant', 'display_name' => 'Default', 'brand' => 'anthropic', 'is_active' => true, 'is_internal' => true]);
    $this->workspace = Workspace::factory()->create();
    $this->api = "/api/v1/workspaces/{$this->workspace->id}";
    Passport::actingAs($this->workspace->owner);
});

/** Get the descriptions the bot was last given. */
function lastBotDescriptions(string $token): array
{
    $sent = Http::recorded(fn (HttpRequest $request): bool => str_contains($request->url(), "/bot{$token}/setMy"))->map(fn (array $pair): HttpRequest => $pair[0]);

    return [
        $sent->last(fn (HttpRequest $request): bool => str_ends_with($request->url(), '/setMyDescription'))['description'] ?? null,
        $sent->last(fn (HttpRequest $request): bool => str_ends_with($request->url(), '/setMyShortDescription'))['short_description'] ?? null,
    ];
}

it('presents the bot as the agent deployed on it, and as the platform again once the agent is taken off', function (): void {
    $agent = Agent::query()->findOrFail($this->postJson("{$this->api}/agents", ['name' => 'Shop Helper', 'description' => 'Answers questions about orders and returns.', 'instructions' => 'Answer shop questions.'])->json('data.agent.id'));
    $this->postJson("{$this->api}/agents/{$agent->id}/versions")->assertCreated();
    $account = ChannelAccount::query()->findOrFail($this->postJson("{$this->api}/channels/accounts", ['kind' => 'telegram', 'credentials' => ['token' => $this->token]])->assertCreated()->json('data.account.id'));

    expect(lastBotDescriptions($this->token))->toBe([config('channels.telegram.description'), config('channels.telegram.short_description')]);

    $deployment = $this->postJson("{$this->api}/agents/{$agent->id}/deployments", ['channel_account_id' => $account->id])->assertCreated()->json('data.deployment.id');

    expect(lastBotDescriptions($this->token))->toBe([
        "Shop Helper: Answers questions about orders and returns.\n\nAsk me anything: type, or send a voice message, a photo or a document.",
        'Answers questions about orders and returns.',
    ]);

    $commands = Http::recorded(fn (HttpRequest $request): bool => str_ends_with($request->url(), '/setMyCommands'))->map(fn (array $pair): array => array_column($pair[0]['commands'], 'command'));
    expect($commands->first())->toBe(['help', 'stop', 'link'])->and($commands->last())->toBe(['new', 'help', 'stop', 'link']);

    $this->patchJson("{$this->api}/agents/{$agent->id}", ['name' => 'Order Desk'])->assertOk();
    expect(lastBotDescriptions($this->token)[0])->toStartWith('Order Desk: Answers questions about orders and returns.');

    $sends = Http::recorded()->count();
    $this->patchJson("{$this->api}/agents/{$agent->id}", ['instructions' => 'Answer order questions.'])->assertOk();
    expect(Http::recorded())->toHaveCount($sends);

    $version = $agent->versions()->sole();
    $this->patchJson("{$this->api}/agents/{$agent->id}", ['description' => 'Tracks parcels.'])->assertOk();
    expect(lastBotDescriptions($this->token)[1])->toBe('Tracks parcels.');
    $this->postJson("{$this->api}/agents/{$agent->id}/versions/{$version->version}/restore")->assertOk();
    expect(lastBotDescriptions($this->token)[1])->toBe('Answers questions about orders and returns.');

    $this->artisan('channels:telegram-refresh')->assertSuccessful();
    expect(lastBotDescriptions($this->token)[1])->toBe('Answers questions about orders and returns.');

    $this->deleteJson("{$this->api}/agent-deployments/{$deployment}")->assertNoContent();

    expect(lastBotDescriptions($this->token))->toBe([config('channels.telegram.description'), config('channels.telegram.short_description')]);
});

it('introduces an agent without a description by its name', function (): void {
    $agent = Agent::query()->findOrFail($this->postJson("{$this->api}/agents", ['name' => 'Shop Helper', 'instructions' => 'Answer shop questions.'])->json('data.agent.id'));
    $this->postJson("{$this->api}/agents/{$agent->id}/versions")->assertCreated();
    $account = ChannelAccount::query()->findOrFail($this->postJson("{$this->api}/channels/accounts", ['kind' => 'telegram', 'credentials' => ['token' => $this->token]])->json('data.account.id'));

    $this->postJson("{$this->api}/agents/{$agent->id}/deployments", ['channel_account_id' => $account->id])->assertCreated();

    expect(lastBotDescriptions($this->token))->toBe([
        "I'm Shop Helper, an AI agent.\n\nAsk me anything: type, or send a voice message, a photo or a document.",
        'Shop Helper, an AI agent.',
    ]);
});
