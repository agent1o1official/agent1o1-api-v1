<?php

declare(strict_types=1);

use App\Data\Integrations\NodeDescriptor;
use App\Services\Integrations\Registry\NodeDiscovery;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Get the settings of a node.
 *
 * @return array<string, array<string, mixed>>
 */
function nodeFields(NodeDescriptor $node): array
{
    $properties = $node->configSchema['properties'] ?? [];

    return is_array($properties) ? $properties : [];
}

/**
 * Get every options source a step setting can load from.
 *
 * @return list<string>
 */
function optionSourceNames(): array
{
    return array_keys([...resolve(NodeDiscovery::class)->optionSources(), ...resolve(NodeRegistry::class)->optionSources()]);
}

it('gives every visible field of every node a title and an editor widget', function (): void {
    foreach (resolve(NodeRegistry::class)->descriptors() as $node) {
        foreach (nodeFields($node) as $key => $field) {
            if ($field['x-hidden'] ?? false) {
                continue;
            }

            expect($field)->toHaveKey('title', message: "{$node->type}.{$key} has no title")
                ->and($field)->toHaveKey('x-widget', message: "{$node->type}.{$key} has no x-widget");
        }
    }
});

it('points every dynamic field at a registered options source and real fields it depends on', function (): void {
    $sources = optionSourceNames();
    $checked = 0;

    foreach (resolve(NodeRegistry::class)->descriptors() as $node) {
        $properties = nodeFields($node);

        foreach ($properties as $key => $field) {
            if (! isset($field['x-options'])) {
                continue;
            }

            $checked++;
            expect($sources)->toContain($field['x-options']['source']);

            foreach ([...$field['x-options']['depends_on'], ...$field['x-options']['uses']] as $dependency) {
                expect($properties)->toHaveKey($dependency, message: "{$node->type}.{$key} depends on missing field {$dependency}");
            }
        }
    }

    expect($checked)->toBeGreaterThan(30);
});

it('has a node field for every registered options source', function (): void {
    $used = collect(resolve(NodeRegistry::class)->descriptors())
        ->flatMap(fn (NodeDescriptor $node): array => array_column(nodeFields($node), 'x-options'))
        ->pluck('source')
        ->unique()
        ->all();

    expect(array_values(array_diff(optionSourceNames(), $used)))->toBe([]);
});

it('starts every connected-app node with an account picker for its app', function (): void {
    foreach (resolve(NodeRegistry::class)->descriptors() as $node) {
        if (! $node->requiresConnector) {
            continue;
        }

        $properties = nodeFields($node);

        expect(array_key_first($properties))->toBe('credential_id', $node->type)
            ->and($properties['credential_id']['x-widget'])->toBe('credential')
            ->and($properties['credential_id']['x-connector'])->toBe($node->category);
    }
});

it('offers spreadsheet and tab dropdowns on the google sheets nodes', function (): void {
    $properties = nodeFields(resolve(NodeRegistry::class)->descriptor('google_sheets_get_values') ?? throw new RuntimeException('Missing node.'));

    expect($properties['spreadsheet_id']['x-options']['source'])->toBe('google_sheets.spreadsheets')
        ->and($properties['range']['x-options'])->toMatchArray(['source' => 'google_sheets.sheets', 'depends_on' => ['spreadsheet_id'], 'allow_custom' => true]);
});

it('labels fixed choices', function (): void {
    $operator = nodeFields(resolve(NodeRegistry::class)->descriptor('filter') ?? throw new RuntimeException('Missing node.'))['operator'];

    expect($operator['enum'])->toContain('not_equals')
        ->and($operator['x-enum-labels']['not_equals'])->toBe('Does not equal');
});
