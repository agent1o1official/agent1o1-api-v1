<?php

declare(strict_types=1);

use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Ai\Tools\Runtime\RunCodeTool;
use App\Enums\Runtime\TurnStatus;
use App\Models\Ai\ModelCatalog;
use App\Models\Artifacts\Artifact;
use App\Models\Billing\CreditTransaction;
use App\Models\Runtime\Sandbox;
use App\Models\Runtime\Session;
use App\Models\Runtime\ToolCall;
use App\Models\Runtime\Turn;
use App\Models\Workspaces\Workspace;
use App\Services\Runtime\Browser\BrowserManager;
use App\Services\Runtime\Devices\DeviceManager;
use App\Services\Runtime\Hosts\SessionHosts;
use App\Services\Runtime\Loop\TurnLoop;
use App\Services\Runtime\Sandbox\SandboxManager;
use App\Services\Runtime\Tools\ToolRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Responses\Data\ToolCall as ToolCallData;
use Tests\Fakes\FakeSessionHost;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.pricing.price_enforcement', 'off');
    config()->set('runtime.sandbox.driver', 'e2b');
    config()->set('runtime.sandbox.e2b.api_key', 'e2b-test');
    $model = ModelCatalog::query()->create(['slug' => 'runtime-test-model', 'display_name' => 'Test', 'brand' => 'anthropic', 'is_active' => true]);
    $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);

    $this->host = new FakeSessionHost;
    resolve(SessionHosts::class)->register($this->host);
    $this->workspace = Workspace::factory()->create();
    $this->session = Session::query()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->workspace->owner_id, 'host' => 'fake_host']);
});

it('runs code on the session computer, reuses it, and charges each run', function (): void {
    Http::fake([
        'api.e2b.dev/sandboxes' => Http::response(['sandboxID' => 'sbx1', 'envdAccessToken' => 'tok']),
        'api.e2b.dev/sandboxes/sbx1/timeout' => Http::response([]),
        '49999-sbx1.e2b.app/execute' => Http::response(json_encode(['type' => 'stdout', 'text' => "42\n"])."\n".json_encode(['type' => 'result', 'text' => '42'])),
    ]);
    RuntimeAgent::fake([
        new ToolCallData('call_1', 'run_code', ['code' => 'print(6*7)']), 'It is 42.',
        new ToolCallData('call_2', 'run_code', ['code' => 'print(6*7)', 'language' => 'cobol']), 'Still 42.',
    ]);

    $loop = resolve(TurnLoop::class);
    expect($loop->send($this->session, 'What is 6*7?')->status)->toBe(TurnStatus::Completed);
    $loop->send($this->session, 'Again');

    $sandbox = Sandbox::query()->sole();
    expect(ToolCall::query()->where('tool_call_id', 'call_1')->value('result'))->toContain('"stdout":"42\n"')->toContain('fresh computer')
        ->and(ToolCall::query()->where('tool_call_id', 'call_2')->value('result'))->not->toContain('fresh computer')
        ->and($sandbox->access_token)->toBe('tok')
        ->and(CreditTransaction::query()->where('source_type', 'runtime_tool_call')->count())->toBe(2);
    Http::assertSent(fn (HttpRequest $request): bool => str_contains($request->url(), '/execute') && $request['language'] === 'python');
    Http::assertSentCount(4);
});

it('starts a fresh computer when the old one stopped', function (): void {
    Sandbox::query()->create(['workspace_id' => $this->workspace->id, 'session_id' => $this->session->id, 'provider' => 'e2b', 'provider_sandbox_id' => 'old', 'last_used_at' => now()]);
    Http::fake([
        'api.e2b.dev/sandboxes/old/timeout' => Http::response([], 404),
        'api.e2b.dev/sandboxes' => Http::response(['sandboxID' => 'new']),
        '49999-new.e2b.app/execute' => Http::response(json_encode(['type' => 'error', 'name' => 'NameError', 'value' => 'x'])),
    ]);
    RuntimeAgent::fake([new ToolCallData('call_1', 'run_code', ['code' => 'x']), 'It failed.']);

    resolve(TurnLoop::class)->send($this->session, 'Run x');

    expect(Sandbox::query()->sole()->provider_sandbox_id)->toBe('new')
        ->and(ToolCall::query()->sole()->result)->toContain('NameError: x');
});

it('hands over a file the code saved, as a new version each time, and only from the home folder', function (): void {
    Http::fake([
        'api.e2b.dev/sandboxes' => Http::response(['sandboxID' => 'sbx1', 'envdAccessToken' => 'tok']),
        '49999-sbx1.e2b.app/execute' => Http::response(json_encode(['type' => 'stdout', 'text' => "saved\n"])),
        '49983-sbx1.e2b.app/files?path=%2Fhome%2Fuser%2Fmissing.csv*' => Http::response(['code' => 404, 'message' => 'file not found'], 404),
        '49983-sbx1.e2b.app/files*' => Http::response("a,b\n1,2\n"),
    ]);
    RuntimeAgent::fake([
        new ToolCallData('c1', 'run_code', ['code' => 'df.to_csv("out.csv")']),
        new ToolCallData('c2', 'export_file', ['path' => 'out.csv', 'title' => 'Totals']),
        new ToolCallData('c3', 'export_file', ['path' => '/home/user/out.csv']),
        new ToolCallData('c4', 'export_file', ['path' => '/etc/passwd']),
        new ToolCallData('c5', 'export_file', ['path' => '/home/user/missing.csv']),
        'Here is your file.',
    ]);

    resolve(TurnLoop::class)->send($this->session, 'Make me a CSV');

    $artifact = Artifact::query()->latest('version')->first();
    expect($artifact->version)->toBe(2)
        ->and($artifact->filename)->toBe('out.csv')
        ->and($artifact->mime_type)->toBe('text/csv')
        ->and(ToolCall::query()->where('tool_call_id', 'c4')->value('result'))->toBe('Give the path of a file under /home/user.')
        ->and(ToolCall::query()->where('tool_call_id', 'c5')->value('result'))->toContain('There is no file');
    Http::assertSent(fn (HttpRequest $request): bool => str_contains($request->url(), '49983-sbx1') && $request->hasHeader('X-Access-Token', 'tok'));
});

it('offers code running only with a driver on and a host that allows it, and keeps browser and devices off', function (): void {
    $turn = $this->session->turns()->create(['user_message_id' => $this->session->messages()->create(['role' => 'user', 'content' => 'x'])->id, 'status' => TurnStatus::Running]);
    $names = fn (): array => array_map(fn (object $tool): string => $tool->name(), resolve(ToolRegistry::class)->forTurn($turn, $this->host));

    expect($names())->toContain('run_code');

    $this->host->sandbox = false;
    expect($names())->not->toContain('run_code');

    $this->host->sandbox = true;
    config()->set('runtime.sandbox.driver', 'off');
    app()->forgetInstance(SandboxManager::class);
    expect($names())->not->toContain('run_code')
        ->and(resolve(BrowserManager::class)->current()->isAvailable())->toBeFalse()
        ->and(resolve(DeviceManager::class)->current()->isAvailable())->toBeFalse();
});

it('keeps the computer off the internet, but for the hosts it may reach', function (string $hosts, array $network, string $told): void {
    config()->set('runtime.sandbox.allowed_hosts', $hosts === '' ? [] : explode(',', $hosts));
    Http::fake(['api.e2b.dev/sandboxes' => Http::response(['sandboxID' => 'sbx1'])]);

    resolve(SandboxManager::class)->current()->create(900);

    Http::assertSent(fn (HttpRequest $request): bool => array_diff_key($request->data(), ['templateID' => true, 'timeout' => true]) === $network);
    expect(new RunCodeTool(new Turn)->description())->toContain($told);
})->with([
    'none by default' => ['', ['allow_internet_access' => false], 'no internet access'],
    'allowed hosts' => ['pypi.org,files.pythonhosted.org', ['network' => ['allowOut' => ['pypi.org', 'files.pythonhosted.org'], 'denyOut' => ['0.0.0.0/0']]], 'internet access only to pypi.org, files.pythonhosted.org'],
]);
