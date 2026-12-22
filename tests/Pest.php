<?php

declare(strict_types=1);
use App\Actions\Workflows\PublishWorkflow;
use App\Actions\Workflows\ReplaceWorkflowGraph;
use App\Data\Integrations\NodeContext;
use App\Enums\Admin\SuperAdminRole;
use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Triggers\TriggerType;
use App\Enums\Workspaces\Role;
use App\Jobs\Triggers\PollTriggerJob;
use App\Models\Admin\SuperAdmin;
use App\Models\Admin\SuperAdminToken;
use App\Models\Auth\User;
use App\Models\Billing\Plan;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Triggers\Trigger;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Admin\Auth\SuperAdminTokens;
use App\Services\Admin\Setup\SetupSyncer;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\ClientRepository;
use PragmaRX\Google2FA\Google2FA;
use Stripe\ApiRequestor;
use Tests\Fakes\FakeStripeHttpClient;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
 // ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', fn () => $this->toBe(1));

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/** Create the first-party password client the auth endpoints sign in through. */
function createPasswordClient(): void
{
    $client = resolve(ClientRepository::class)->createPasswordGrantClient('Agent1o1', 'users', confidential: true);

    config()->set('passport.password_client_id', $client->getKey());
    config()->set('passport.password_client_secret', $client->plainSecret);
}

/**
 * Turn Stripe and Razorpay on with test keys, clear every gateway price, and answer Stripe from canned JSON.
 *
 * Any call a test hasn't set up fails, so no test reaches a real gateway.
 *
 * @param  array<string, array<string, mixed>>  $stripeResponses  Keyed by "METHOD path".
 */
function fakePayments(array $stripeResponses = []): FakeStripeHttpClient
{
    Plan::query()->update(collect(BillingInterval::cases())
        ->flatMap(fn (BillingInterval $interval): array => array_filter([$interval->gatewayPriceColumn(PaymentGateway::Stripe), $interval->gatewayPriceColumn(PaymentGateway::Razorpay)]))
        ->mapWithKeys(fn (string $column): array => [$column => null])
        ->all());

    config()->set('payments.gateways.stripe.secret', 'sk_test_123');
    config()->set('payments.gateways.razorpay', [...config()->array('payments.gateways.razorpay'), 'enabled' => true, 'key_id' => 'rzp_test', 'key_secret' => 'rzp_secret']);

    $stripe = new FakeStripeHttpClient($stripeResponses);
    ApiRequestor::setHttpClient($stripe);
    Http::preventStrayRequests();

    return $stripe;
}

/** Add a new user to the workspace with the role, and return them. */
function workspaceMember(Workspace $workspace, Role $role = Role::Member): User
{
    $user = User::factory()->create();
    $workspace->members()->create(['user_id' => $user->id, 'role' => $role, 'joined_at' => now()]);

    return $user;
}

/** Make a super admin with two-factor set up. */
function superAdmin(SuperAdminRole $role = SuperAdminRole::Owner, array $attributes = []): SuperAdmin
{
    return SuperAdmin::factory()->role($role)->withTwoFactor()->create($attributes);
}

/**
 * Get an Authorization header with a fresh token for a super admin.
 *
 * @return array<string, string>
 */
function superAdminHeaders(SuperAdmin $admin, string $scope = SuperAdminToken::SCOPE_FULL): array
{
    return ['Authorization' => 'Bearer '.resolve(SuperAdminTokens::class)->issue($admin, $scope)['access_token']];
}

/** Get the code an authenticator app shows now. */
function superAdminTotp(SuperAdmin $admin): string
{
    return resolve(Google2FA::class)->getCurrentOtp((string) $admin->two_factor_secret);
}

/**
 * Get the reason and fresh code a sensitive change needs.
 *
 * @param  array<string, mixed>  $payload
 *
 * @return array<string, mixed>
 */
function stepUp(SuperAdmin $admin, array $payload = []): array
{
    return ['reason' => 'Verified request from the account owner', 'totp_code' => superAdminTotp($admin), ...$payload];
}

/** Bring setup datasets in line with the code, as setup:catalog:sync does, with what they depend on. */
function syncSetup(string ...$datasets): void
{
    resolve(SetupSyncer::class)->sync(array_values($datasets), force: true);
}

/**
 * Run one node in a workspace, as a workflow step would, and get its output.
 *
 * @param  array<string, mixed>  $config
 * @param  array<string, mixed>  $input  What the run and earlier steps produced, under input and nodes.
 *
 * @return array<string, mixed>
 */
function runNode(string $type, array $config, ?Workspace $workspace = null, array $input = []): array
{
    $workspace ??= Workspace::factory()->create();

    return resolve(NodeRegistry::class)->resolve($type)->execute(new NodeContext($workspace->id, $workspace->owner_id, (string) str()->uuid(), $input), $config);
}

/**
 * Connect an app in a workspace, as its default account.
 *
 * @param  array<string, mixed>  $data
 */
function connectAccount(string $app, array $data, Workspace $workspace): ConnectorCredential
{
    $connector = Connector::query()->where('key', $app)->first() ?? Connector::factory()->create(['key' => $app]);

    return ConnectorCredential::query()->create(['workspace_id' => $workspace->id, 'connector_id' => $connector->id, 'created_by' => $workspace->owner_id, 'name' => 'Main', 'data' => $data, 'is_default' => true]);
}

/**
 * Get what a node runs with in a new workspace with the app connected.
 *
 * @param  array<string, mixed>  $data
 */
function appContext(string $app, array $data): NodeContext
{
    $workspace = Workspace::factory()->create();
    connectAccount($app, $data, $workspace);

    return new NodeContext($workspace->id, $workspace->owner_id, (string) str()->uuid());
}

/** Make an empty workflow in a workspace. */
function appWorkflow(Workspace $workspace): Workflow
{
    return Workflow::query()->create(['workspace_id' => $workspace->id, 'name' => 'Triggers', 'slug' => 'triggers-'.str()->random(6)]);
}

/**
 * Save a graph and publish it as the workspace's owner.
 *
 * @param  array{nodes: list<array<string, mixed>>, edges: list<array<string, mixed>>}  $graph
 */
function publishAppGraph(Workflow $workflow, array $graph): void
{
    resolve(ReplaceWorkflowGraph::class)->handle($workflow, $graph);
    resolve(PublishWorkflow::class)->handle($workflow->refresh(), publisher: $workflow->workspace->owner);
}

/** Run a poll now, even when the queue is faked. */
function pollNow(PollTriggerJob $job): void
{
    resolve(Dispatcher::class)->dispatchNow($job);
}

/** Stand in for a queued poll having run, so the next one asked for is queued rather than merged into it. */
function finishQueuedPoll(Trigger $trigger): void
{
    new UniqueLock(Cache::driver())->release(new PollTriggerJob($trigger));
}

/**
 * Make a webhook trigger for a published workflow in a workspace.
 *
 * @param  array<string, mixed>  $attributes
 */
function webhookTrigger(Workspace $workspace, array $attributes = []): Trigger
{
    $workflow = appWorkflow($workspace);
    publishAppGraph($workflow, ['nodes' => [['key' => 'start', 'type' => 'transform', 'config' => ['mapping' => []]]], 'edges' => []]);
    $trigger = new Trigger;
    $trigger->forceFill(['workspace_id' => $workspace->id, 'target_type' => 'workflow', 'target_id' => $workflow->id, 'type' => TriggerType::Webhook, 'token' => str()->random(64), 'config' => [], 'is_active' => true, 'created_by' => $workspace->owner_id, ...$attributes])->save();

    return $trigger;
}
