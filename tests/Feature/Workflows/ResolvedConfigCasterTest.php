<?php

declare(strict_types=1);

use App\Exceptions\Workflows\InvalidNodeInput;
use App\Services\Workflows\Templates\ResolvedConfigCaster;
use App\Services\Workflows\Validation\ConfigSchemaValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function caster(): ResolvedConfigCaster
{
    return new ResolvedConfigCaster(new ConfigSchemaValidator);
}

$schema = [
    'type' => 'object',
    'required' => ['channel'],
    'properties' => [
        'channel' => ['type' => 'string'],
        'limit' => ['type' => 'integer'],
        'unfurl' => ['type' => 'boolean'],
        'labels' => ['type' => 'array', 'items' => ['type' => 'string']],
        'headers' => ['type' => 'object'],
    ],
];

it('converts templated values to the type the schema declares', function () use ($schema): void {
    $raw = [
        'channel' => '{{ nodes.a.channel }}',
        'limit' => '{{ nodes.a.limit }}',
        'unfurl' => '{{ nodes.a.unfurl }}',
        'labels' => '{{ nodes.a.labels }}',
        'headers' => '{{ nodes.a.headers }}',
    ];
    $resolved = ['channel' => 42, 'limit' => '10', 'unfurl' => 'true', 'labels' => '["x","y"]', 'headers' => '{"X-Id":"1"}'];

    expect(caster()->cast($schema, $raw, $resolved))->toBe([
        'channel' => '42',
        'limit' => 10,
        'unfurl' => true,
        'labels' => ['x', 'y'],
        'headers' => ['X-Id' => '1'],
    ]);
});

it('wraps a single templated value into a list field', function () use ($schema): void {
    $config = caster()->cast($schema, ['channel' => 'c', 'labels' => '{{ nodes.a.label }}'], ['channel' => 'c', 'labels' => 'urgent']);

    expect($config['labels'])->toBe(['urgent']);
});

it('leaves literal values exactly as configured', function () use ($schema): void {
    $config = ['channel' => 'general', 'limit' => 5];

    expect(caster()->cast($schema, $config, $config))->toBe($config);
});

it('drops an optional templated field that resolved to nothing so the node default applies', function () use ($schema): void {
    $config = caster()->cast($schema, ['channel' => 'c', 'limit' => '{{ nodes.a.missing }}'], ['channel' => 'c', 'limit' => null]);

    expect($config)->toBe(['channel' => 'c']);
});

it('reports a required templated field that resolved to nothing', function () use ($schema): void {
    caster()->cast($schema, ['channel' => '{{ nodes.a.missing }}'], ['channel' => null]);
})->throws(InvalidNodeInput::class, 'Channel is required.');

it('reports a templated value that cannot be converted', function () use ($schema): void {
    caster()->cast($schema, ['channel' => 'c', 'limit' => '{{ nodes.a.limit }}'], ['channel' => 'c', 'limit' => 'lots']);
})->throws(InvalidNodeInput::class, 'Limit must be a whole number.');
