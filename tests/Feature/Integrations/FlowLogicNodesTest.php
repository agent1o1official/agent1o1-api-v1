<?php

declare(strict_types=1);

use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create();
});

it('routes to the first matching condition, falling back to default', function (): void {
    $config = ['conditions' => [
        ['path' => 'input.status', 'operator' => 'equals', 'value' => 'open', 'result' => 'is_open'],
        ['path' => 'input.status', 'operator' => 'equals', 'value' => 'closed', 'result' => 'is_closed'],
    ]];

    expect(runNode('router', $config, $this->workspace, ['input' => ['status' => 'closed']]))->toBe(['result' => 'is_closed'])
        ->and(runNode('router', $config, $this->workspace, ['input' => ['status' => 'unknown']]))->toBe(['result' => 'default']);
});

it('routes on operators the filter also understands, with no compare-to value', function (): void {
    $config = ['conditions' => [
        ['path' => 'input.email', 'operator' => 'is_empty', 'result' => 'missing'],
        ['path' => 'input.email', 'operator' => 'ends_with', 'value' => '@acme.com', 'result' => 'internal'],
    ]];

    expect(runNode('router', $config, $this->workspace, ['input' => ['email' => '']]))->toBe(['result' => 'missing'])
        ->and(runNode('router', $config, $this->workspace, ['input' => ['email' => 'a@acme.com']]))->toBe(['result' => 'internal'])
        ->and(runNode('router', $config, $this->workspace, ['input' => ['email' => 'a@other.com']]))->toBe(['result' => 'default']);
});

it('gates on a single condition as passed or failed, treating zero as a value', function (): void {
    $config = ['path' => 'input.count', 'operator' => 'greater_than', 'value' => 5];

    expect(runNode('filter', $config, $this->workspace, ['input' => ['count' => 10]]))->toBe(['result' => 'passed', 'passed' => true])
        ->and(runNode('filter', $config, $this->workspace, ['input' => ['count' => 1]]))->toBe(['result' => 'failed', 'passed' => false])
        ->and(runNode('filter', ['path' => 'input.count', 'operator' => 'is_not_empty'], $this->workspace, ['input' => ['count' => 0]])['passed'])->toBeTrue();
});

it('fails loudly on an unknown operator instead of passing', function (): void {
    expect(fn (): array => runNode('filter', ['path' => 'input.a', 'operator' => 'nope'], $this->workspace, ['input' => ['a' => 1]]))->toThrow(InvalidArgumentException::class);
});
