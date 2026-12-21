<?php

declare(strict_types=1);

use App\Enums\Integrations\ConnectorAuthType;
use App\Exceptions\Integrations\ConnectorFailed;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Integrations\NodeCategory;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Apps\Email\SmtpMailer;
use App\Services\Integrations\Credentials\AccountChecker;
use App\Services\Integrations\Credentials\CredentialResolver;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
});

/**
 * Save an account of a seeded messaging app in a new workspace, holding the fields a member typed.
 *
 * @param  array<string, mixed>  $data
 */
function messagingConnectorAccount(string $key, array $data): ConnectorCredential
{
    syncSetup('connectors');
    $workspace = Workspace::factory()->create();

    return ConnectorCredential::query()->create([
        'workspace_id' => $workspace->id,
        'connector_id' => Connector::query()->where('key', $key)->sole()->id,
        'created_by' => $workspace->owner_id,
        'name' => 'Main',
        'data' => $data,
    ]);
}

/**
 * Check an account the way the Test button does, and get the result as the API shows it.
 *
 * @return array{ok: bool, message: string, account: string|null}
 */
function messagingConnectorCheck(ConnectorCredential $credential): array
{
    return resolve(AccountChecker::class)->check($credential)->toArray();
}

describe('messaging connectors', function (): void {
    it('seeds the four connectors with the form a member fills in, and a node category each', function (): void {
        syncSetup('connectors', 'app-node-categories');

        $fields = fn (string $key): array => collect(Connector::query()->where('key', $key)->firstOrFail()->fields)->keyBy('name')->all();

        expect(Connector::query()->where('key', 'telegram')->firstOrFail()->auth_type)->toBe(ConnectorAuthType::ApiKey)
            ->and(Connector::query()->where('key', 'twilio')->firstOrFail()->auth_type)->toBe(ConnectorAuthType::BasicAuth)
            ->and($fields('telegram'))->toHaveKeys(['api_key'])
            ->and($fields('telegram')['api_key'])->toMatchArray(['label' => 'Bot token', 'secret' => true, 'required' => true])
            ->and($fields('discord'))->toHaveKeys(['api_key', 'application_id', 'public_key'])
            ->and($fields('discord')['application_id']['required'])->toBeFalse()
            ->and($fields('twilio'))->toHaveKeys(['account_sid', 'api_key'])
            ->and($fields('smtp'))->toHaveKeys(['host', 'port', 'encryption', 'username', 'api_key', 'from_address', 'from_name'])
            ->and($fields('smtp')['host']['required'])->toBeTrue()
            ->and(NodeCategory::query()->whereIn('slug', ['telegram', 'discord', 'twilio', 'smtp'])->where('kind', 'app')->count())->toBe(4);

        foreach (['telegram', 'discord', 'twilio', 'smtp'] as $key) {
            $connector = Connector::query()->where('key', $key)->firstOrFail();

            expect($connector->isOAuth())->toBeFalse();
        }
    });

    it('has a connector and a category for every connected node of the four families', function (): void {
        syncSetup('connectors', 'app-node-categories');

        $categories = collect(resolve(NodeRegistry::class)->descriptors())
            ->filter(fn ($node): bool => $node->requiresConnector)
            ->map(fn ($node): string => $node->category)
            ->filter(fn (string $category): bool => in_array($category, ['telegram', 'discord', 'twilio', 'smtp'], true))
            ->unique()->sort()->values()->all();

        expect($categories)->toBe(['discord', 'smtp', 'telegram', 'twilio'])
            ->and(NodeCategory::query()->whereIn('slug', $categories)->count())->toBe(4);
    });

    it('reads the whole stored account for the apps whose login is more than one token', function (): void {
        $account = messagingConnectorAccount('twilio', ['account_sid' => 'AC'.str_repeat('1', 32), 'api_key' => 'token']);
        $resolver = resolve(CredentialResolver::class);

        expect($resolver->resolve('twilio', $account->workspace_id, null, $account->id)->data)->toBe(['account_sid' => 'AC'.str_repeat('1', 32), 'api_key' => 'token']);

        $other = messagingConnectorAccount('twilio', ['account_sid' => 'AC'.str_repeat('2', 32), 'api_key' => 'other']);

        expect(fn () => $resolver->resolve('twilio', $account->workspace_id, null, $other->id))->toThrow(ConnectorFailed::class, "isn't connected in this workspace");
    });
});

describe('saving a messaging connection', function (): void {
    it('refuses one that is missing a field its form requires, and says which', function (): void {
        $workspace = Workspace::factory()->create();
        syncSetup('connectors');
        $twilio = Connector::query()->where('key', 'twilio')->firstOrFail();
        $smtp = Connector::query()->where('key', 'smtp')->firstOrFail();
        Passport::actingAs($workspace->owner);

        $missing = $this->postJson("/api/v1/workspaces/{$workspace->id}/connector-credentials", ['connector_id' => $twilio->id, 'name' => 'Twilio', 'data' => ['account_sid' => 'AC'.str_repeat('1', 32), 'api_key' => '  ']]);

        $missing->assertStatus(422);
        expect($missing->getContent())->toContain('Auth token')->not->toContain('Account SID');
        expect(ConnectorCredential::query()->where('name', 'Twilio')->exists())->toBeFalse();

        $this->postJson("/api/v1/workspaces/{$workspace->id}/connector-credentials", ['connector_id' => $twilio->id, 'name' => 'Twilio', 'data' => ['account_sid' => 'AC'.str_repeat('1', 32), 'api_key' => 'token']])->assertCreated();

        $this->postJson("/api/v1/workspaces/{$workspace->id}/connector-credentials", ['connector_id' => $smtp->id, 'name' => 'Mail', 'data' => ['host' => 'smtp.example.test', 'port' => 587, 'from_address' => 'hello@acme.test']])->assertCreated();

        $credential = ConnectorCredential::query()->where('name', 'Mail')->firstOrFail();
        $this->patchJson("/api/v1/workspaces/{$workspace->id}/connector-credentials/{$credential->id}", ['data' => ['port' => 587]])->assertStatus(422);
        $this->patchJson("/api/v1/workspaces/{$workspace->id}/connector-credentials/{$credential->id}", ['name' => 'Mail renamed'])->assertOk();
    });
});

describe('messaging connection checks', function (): void {
    it('asks Telegram, Discord and Twilio who the keys belong to', function (): void {
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['id' => 1, 'username' => 'acme_bot']]),
            'discord.com/*' => Http::response(['id' => '1', 'username' => 'Acme Bot']),
            'api.twilio.com/*' => Http::response(['friendly_name' => 'Acme Inc', 'status' => 'active']),
        ]);

        $telegram = messagingConnectorCheck(messagingConnectorAccount('telegram', ['api_key' => '123:ABC']));
        $discord = messagingConnectorCheck(messagingConnectorAccount('discord', ['api_key' => 'bot-token']));
        $twilio = messagingConnectorCheck(messagingConnectorAccount('twilio', ['account_sid' => 'AC'.str_repeat('1', 32), 'api_key' => 'token']));

        expect($telegram)->toMatchArray(['ok' => true, 'account' => '@acme_bot'])
            ->and($discord)->toMatchArray(['ok' => true, 'account' => 'Acme Bot'])
            ->and($twilio)->toMatchArray(['ok' => true, 'account' => 'Acme Inc']);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.telegram.org/bot123:ABC/getMe');
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bot bot-token'));
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Basic '.base64_encode('AC'.str_repeat('1', 32).':token')));
    });

    it('says when a bot token or an auth token is refused, and what is missing', function (): void {
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => false, 'error_code' => 401, 'description' => 'Unauthorized'], 401),
            'discord.com/*' => Http::response(['message' => '401: Unauthorized', 'code' => 0], 401),
            'api.twilio.com/*' => Http::response(['code' => 20003, 'message' => 'Authenticate'], 401),
        ]);

        expect(messagingConnectorCheck(messagingConnectorAccount('telegram', ['api_key' => 'bad']))['ok'])->toBeFalse()
            ->and(messagingConnectorCheck(messagingConnectorAccount('discord', ['api_key' => 'bad']))['message'])->toContain('rejected')
            ->and(messagingConnectorCheck(messagingConnectorAccount('twilio', ['account_sid' => 'AC'.str_repeat('1', 32), 'api_key' => 'bad']))['ok'])->toBeFalse()
            ->and(messagingConnectorCheck(messagingConnectorAccount('twilio', ['api_key' => 'token-only']))['message'])->toContain('both the account SID and the auth token');
    });

    it('checks that the mail server accepts the login, and says what it said when it does not', function (): void {
        $this->partialMock(SmtpMailer::class, fn ($mailer) => $mailer->shouldReceive('verify')->twice()->andReturnUsing(function (array $account): void {
            if (($account['api_key'] ?? '') === 'wrong') {
                throw new Exception('Expected response code "250" but got code "535", with message "535 Authentication failed".');
            }
        }));
        $settings = ['host' => 'smtp.example.test', 'port' => 587, 'username' => 'u', 'from_address' => 'hello@acme.test'];

        $good = messagingConnectorCheck(messagingConnectorAccount('smtp', [...$settings, 'api_key' => 'right']));
        $bad = messagingConnectorCheck(messagingConnectorAccount('smtp', [...$settings, 'api_key' => 'wrong']));

        expect($good)->toMatchArray(['ok' => true, 'account' => 'hello@acme.test'])
            ->and($bad['ok'])->toBeFalse()
            ->and($bad['message'])->toContain('did not accept these settings')->toContain('535');
    });
});
