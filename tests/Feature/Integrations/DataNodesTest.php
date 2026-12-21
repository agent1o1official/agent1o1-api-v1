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
    expect(new SafeHttp(fn (string $host): array => [$ip])->problemWith('https://sneaky.example.com/'))->toContain('private or reserved address')
        ->and((new SafeHttp)->problemWith("http://[{$ip}]/"))->toContain('private or reserved address');
})->with(['::ffff:127.0.0.1', '::ffff:a9fe:a9fe', '64:ff9b::a00:5', '2002:c0a8:0101::1']);

it('allows ipv6 addresses that carry a public ipv4 address', function (): void {
    expect(new SafeHttp(fn (string $host): array => ['::ffff:93.184.216.34'])->problemWith('https://example.com/'))->toBeNull();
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

it('keeps every csv column when generated headings collide with explicit ones', function (): void {
    $node = resolve(NodeRegistry::class)->resolve('csv_parse');

    $output = $node->execute($this->context, ['text' => "name,name,name_2,,column_5,0\na,b,c,d,e,f"]);

    expect($output['headers'])->toBe(['name', 'name_3', 'name_2', 'column_4', 'column_5', '0'])
        ->and(array_values($output['rows'][0]))->toBe(['a', 'b', 'c', 'd', 'e', 'f']);
});

it('keeps rows that follow a long run of blank csv lines', function (): void {
    $node = resolve(NodeRegistry::class)->resolve('csv_parse');

    $output = $node->execute($this->context, ['text' => "a,b\n1,2\n".str_repeat("\n", 20001).'3,4']);

    expect($output['row_count'])->toBe(2)
        ->and($output['rows'][1])->toBe(['a' => '3', 'b' => '4']);
});

it('rejects a csv with more rows than the limit', function (): void {
    $node = resolve(NodeRegistry::class)->resolve('csv_parse');

    $node->execute($this->context, ['text' => "a\n".implode("\n", array_fill(0, 20001, 'x'))]);
})->throws(InvalidArgumentException::class, 'more than 20,000 rows');

it('detects the separator outside quoted text', function (): void {
    $node = resolve(NodeRegistry::class)->resolve('csv_parse');

    $output = $node->execute($this->context, ['text' => "name;comment\nAnn;\"apples,pears,plums,oranges\""]);

    expect($output['headers'])->toBe(['name', 'comment'])
        ->and($output['rows'][0]['comment'])->toBe('apples,pears,plums,oranges');
});

it('accepts 200 csv columns and rejects 201 before returning rows', function (): void {
    $node = resolve(NodeRegistry::class)->resolve('csv_parse');
    $row = fn (int $columns): string => implode(',', range(1, $columns));

    expect($node->execute($this->context, ['text' => $row(200)."\n".$row(200)])['headers'])->toHaveCount(200);

    $node->execute($this->context, ['text' => $row(200)."\n".$row(201)]);
})->throws(InvalidArgumentException::class, 'more than 200 columns');

it('shows an iso date with its own offset in the selected timezone', function (): void {
    $node = resolve(NodeRegistry::class)->resolve('date_time');
    $config = ['operation' => 'format', 'timezone' => 'Asia/Kolkata', 'format' => 'H:i'];

    $iso = $node->execute($this->context, [...$config, 'value' => '2026-03-01T14:30:00Z']);
    $numeric = $node->execute($this->context, [...$config, 'value' => 1772375400]);

    expect($iso['result'])->toBe('20:00')
        ->and($iso)->toBe($numeric);
});

it('starts a counter or list from a locked row, adding to it and restarting once it expires', function (): void {
    $node = resolve(NodeRegistry::class)->resolve('data_store');

    $node->execute($this->context, ['operation' => 'increment', 'key' => 'hits', 'amount' => 2, 'expires_in_days' => 1]);
    expect($node->execute($this->context, ['operation' => 'increment', 'key' => 'hits', 'amount' => 3])['value'])->toBe(5);

    $node->execute($this->context, ['operation' => 'append', 'key' => 'seen', 'value' => 'a']);
    expect($node->execute($this->context, ['operation' => 'append', 'key' => 'seen', 'value' => 'b'])['value'])->toBe(['a', 'b']);

    $this->travel(2)->days();
    expect($node->execute($this->context, ['operation' => 'increment', 'key' => 'hits', 'amount' => 1])['value'])->toBe(1);
});
