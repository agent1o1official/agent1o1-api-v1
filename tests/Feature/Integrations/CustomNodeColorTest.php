<?php

declare(strict_types=1);

use App\Models\Integrations\CustomNode;
use App\Models\Integrations\NodeCategory;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    syncSetup('app-node-categories');
    $this->workspace = Workspace::factory()->create();
    $this->category = NodeCategory::query()->where('slug', 'custom')->sole();
    $this->url = "/api/v1/workspaces/{$this->workspace->id}/nodes";
    Passport::actingAs($this->workspace->owner);
});

it('refuses a custom node colour that is not a hex colour, since the editor draws it into html', function (string $color): void {
    $this->postJson($this->url, ['category_id' => $this->category->id, 'name' => 'Lookup', 'color' => $color, 'config_schema' => ['type' => 'object']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('color');

    expect(CustomNode::query()->count())->toBe(0);
})->with([
    'attribute breakout' => '"onclick=alert(1) ',
    'css name' => 'red',
    'short hex' => '#f00',
    'hex with alpha' => '#ff000080',
]);

it('keeps a hex colour, and refuses any other on an update', function (): void {
    $id = $this->postJson($this->url, ['category_id' => $this->category->id, 'name' => 'Lookup', 'color' => '#6366F1', 'config_schema' => ['type' => 'object']])->assertCreated()->json('data.node.id');

    $this->patchJson("{$this->url}/{$id}", ['color' => '"onclick=alert(1) '])->assertUnprocessable()->assertJsonValidationErrors('color');

    expect(CustomNode::query()->sole()->color)->toBe('#6366F1');
});
