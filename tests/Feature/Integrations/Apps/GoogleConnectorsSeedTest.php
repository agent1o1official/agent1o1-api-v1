<?php

declare(strict_types=1);

use App\Data\Integrations\NodeDescriptor;
use App\Enums\Integrations\ConnectorAuthType;
use App\Enums\Integrations\NodeCategoryKind;
use App\Models\Integrations\Connector;
use App\Models\Integrations\NodeCategory;
use App\Services\Integrations\Registry\NodeCatalog;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Get the scopes a seeded connector asks for.
 *
 * @return list<string>
 */
function seededConnectorScopes(string $key): array
{
    return Connector::query()->where('key', $key)->firstOrFail()->oauth['scopes'];
}

it('seeds a connector and a node category for every google node family', function (): void {
    syncSetup('connectors', 'app-node-categories');

    $categories = collect(resolve(NodeRegistry::class)->descriptors())
        ->filter(fn (NodeDescriptor $node): bool => $node->requiresConnector)
        ->map(fn (NodeDescriptor $node): string => $node->category)
        ->filter(fn (string $category): bool => $category === 'gmail' || str_starts_with($category, 'google_'))
        ->unique()
        ->sort()
        ->values();

    expect($categories->all())->toBe([
        'gmail', 'google_analytics', 'google_calendar', 'google_contacts', 'google_docs', 'google_drive',
        'google_forms', 'google_search_console', 'google_sheets', 'google_slides', 'google_tasks', 'google_youtube',
    ]);

    foreach ($categories as $key) {
        $connector = Connector::query()->where('key', $key)->first();

        expect($connector)->not->toBeNull("No connector seeded for {$key}")
            ->and($connector->auth_type)->toBe(ConnectorAuthType::OAuth2)
            ->and($connector->oauth['authorize_url'])->toBe('https://accounts.google.com/o/oauth2/v2/auth')
            ->and($connector->oauth['authorize_params'])->toMatchArray(['access_type' => 'offline', 'prompt' => 'consent'])
            ->and($connector->oauth['scopes'])->not->toBeEmpty()
            ->and(config("connectors.{$key}.client_id"))->toBe(config('connectors.gmail.client_id'));

        expect(NodeCategory::query()->where('slug', $key)->where('kind', NodeCategoryKind::App)->exists())->toBeTrue("No node category for {$key}");
    }
});

it('asks each new google app only for the scopes it needs', function (): void {
    syncSetup('connectors');

    expect(seededConnectorScopes('google_tasks'))->toBe(['https://www.googleapis.com/auth/tasks'])
        ->and(seededConnectorScopes('google_contacts'))->toBe(['https://www.googleapis.com/auth/contacts'])
        ->and(seededConnectorScopes('google_youtube'))->toBe(['https://www.googleapis.com/auth/youtube.force-ssl', 'https://www.googleapis.com/auth/youtube.upload'])
        ->and(seededConnectorScopes('google_analytics'))->toBe(['https://www.googleapis.com/auth/analytics.readonly'])
        ->and(seededConnectorScopes('google_search_console'))->toBe(['https://www.googleapis.com/auth/webmasters.readonly'])
        ->and(seededConnectorScopes('google_forms'))->toContain('https://www.googleapis.com/auth/forms.responses.readonly')
        ->and(seededConnectorScopes('google_slides'))->toContain('https://www.googleapis.com/auth/presentations');
});

it('asks Sheets and Docs for Drive file metadata, which their instant triggers need', function (): void {
    syncSetup('connectors');

    foreach (['google_sheets', 'google_docs'] as $key) {
        expect(seededConnectorScopes($key))->toContain('https://www.googleapis.com/auth/drive.metadata.readonly');
    }
});

it('offers every Google trigger in the Triggers & Events catalog', function (): void {
    $triggers = resolve(NodeCatalog::class)->triggers()
        ->filter(fn (array $entry): bool => $entry['category'] === 'gmail' || str_starts_with((string) $entry['category'], 'google_'))
        ->pluck('name')
        ->sort()
        ->values()
        ->all();

    expect($triggers)->toBe([
        'Gmail: New email',
        'Gmail: New email with attachment',
        'Google Calendar: Event cancelled',
        'Google Calendar: Event starting soon',
        'Google Calendar: Event updated',
        'Google Calendar: New event',
        'Google Contacts: Contact added or updated',
        'Google Contacts: New contact',
        'Google Docs: Document updated',
        'Google Drive: File trashed',
        'Google Drive: File updated',
        'Google Drive: New file',
        'Google Forms: New response',
        'Google Sheets: New row',
        'Google Sheets: Row added or updated',
        'Google Sheets: Row deleted',
        'Google Tasks: New task',
        'Google Tasks: Task completed',
        'Google Tasks: Task due soon',
        'YouTube: New comment',
        'YouTube: New subscriber',
        'YouTube: New video',
    ]);
});

it('asks Slack and GitHub for every permission their nodes and triggers use', function (): void {
    syncSetup('connectors');

    expect(seededConnectorScopes('slack'))->toContain('chat:write', 'im:write', 'reactions:write', 'pins:write', 'files:write', 'users:read.email', 'channels:manage', 'channels:join', 'app_mentions:read')
        ->and(seededConnectorScopes('github'))->toContain('repo', 'workflow', 'gist', 'read:org', 'notifications');
});
