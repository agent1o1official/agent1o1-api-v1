<?php

declare(strict_types=1);

use App\Data\Integrations\NodeContext;
use App\Models\Workspaces\Workspace;
use App\Services\Http\SafeHttp;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->workspace = Workspace::factory()->create();
    $this->context = new NodeContext($this->workspace->id, input: ['nodes' => ['fetch' => ['output' => ['email' => 'ana@example.com', 'name' => 'ana']]]]);
});

it('maps fields from earlier steps', function (): void {
    $output = resolve(NodeRegistry::class)->resolve('transform')->execute($this->context, ['mapping' => ['email' => 'nodes.fetch.output.email']]);

    expect($output)->toBe(['email' => 'ana@example.com']);
});

it('runs whitelisted operations on earlier output', function (): void {
    $output = resolve(NodeRegistry::class)->resolve('run_code')->execute($this->context, ['operations' => [
        ['op' => 'uppercase', 'path' => 'nodes.fetch.output.name', 'output' => 'shout'],
        ['op' => 'concat', 'paths' => ['nodes.fetch.output.name', 'nodes.fetch.output.email'], 'output' => 'joined'],
    ]]);

    expect($output)->toBe(['shout' => 'ANA', 'joined' => 'anaana@example.com']);
});

it('keeps values per workspace and lists them by prefix, wildcards included', function (): void {
    $node = resolve(NodeRegistry::class)->resolve('data_store');

    $node->execute($this->context, ['operation' => 'set', 'key' => 'order_1', 'value' => '41']);
    $node->execute($this->context, ['operation' => 'set', 'key' => 'orderX2', 'value' => '42']);
    $node->execute(new NodeContext(Workspace::factory()->create()->id), ['operation' => 'set', 'key' => 'order_3', 'value' => '43']);

    expect($node->execute($this->context, ['operation' => 'get', 'key' => 'order_1'])['value'])->toBe('41')
        ->and($node->execute($this->context, ['operation' => 'list_keys', 'prefix' => 'order_'])['keys'])->toBe(['order_1']);
});

it('calls an api but never follows a redirect to a private address', function (): void {
    $this->app->instance(SafeHttp::class, new SafeHttp(fn (string $host): array => $host === 'api.example.com' ? ['93.184.216.34'] : ['10.0.0.5']));
    Http::fake([
        'api.example.com/start' => Http::response('', 302, ['Location' => 'https://internal.example.com/secret']),
    ]);

    expect(fn () => resolve(NodeRegistry::class)->resolve('call_api')->execute($this->context, ['method' => 'GET', 'url' => 'https://api.example.com/start']))
        ->toThrow(InvalidArgumentException::class, 'private or reserved address');

    Http::assertSentCount(1);
});

it('refuses ipv6 addresses that carry a private ipv4 address', function (string $ip): void {
    expect((new SafeHttp(fn (string $host): array => [$ip]))->problemWith('https://sneaky.example.com/'))->toContain('private or reserved address')
        ->and((new SafeHttp)->problemWith("http://[{$ip}]/"))->toContain('private or reserved address');
})->with(['::ffff:127.0.0.1', '::ffff:a9fe:a9fe', '64:ff9b::a00:5', '2002:c0a8:0101::1']);

it('allows ipv6 addresses that carry a public ipv4 address', function (): void {
    expect((new SafeHttp(fn (string $host): array => ['::ffff:93.184.216.34']))->problemWith('https://example.com/'))->toBeNull();
});

it('drops credentials when a redirect leaves the site', function (): void {
    $this->app->instance(SafeHttp::class, new SafeHttp(fn (string $host): array => ['93.184.216.34']));
    Http::fake([
        'api.example.com/start' => Http::response('', 302, ['Location' => 'https://other.example.org/landing']),
        'other.example.org/landing' => Http::response(['ok' => true]),
    ]);

    resolve(NodeRegistry::class)->resolve('call_api')->execute($this->context, ['method' => 'GET', 'url' => 'https://api.example.com/start', 'headers' => ['Authorization' => 'Bearer secret']]);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'other.example.org') && ! $request->hasHeader('Authorization'));
});
