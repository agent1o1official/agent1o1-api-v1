<?php

declare(strict_types=1);

use App\Data\Integrations\NodeContext;
use App\Exceptions\Integrations\ConnectorFailed;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Apps\GoogleCalendar\Nodes\GoogleCalendarCreateEventNode;
use App\Services\Integrations\Apps\GoogleCalendar\Nodes\GoogleCalendarDeleteEventNode;
use App\Services\Integrations\Apps\GoogleCalendar\Nodes\GoogleCalendarListCancelledEventsNode;
use App\Services\Integrations\Apps\GoogleCalendar\Nodes\GoogleCalendarListEventsNode;
use App\Services\Integrations\Apps\GoogleCalendar\Nodes\GoogleCalendarListUpcomingEventsNode;
use App\Services\Integrations\Apps\GoogleCalendar\Nodes\GoogleCalendarListUpdatedEventsNode;
use App\Services\Integrations\Registry\AsNode;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    syncSetup('connectors');
    $this->workspace = Workspace::factory()->create();
    $this->credential = ConnectorCredential::query()->create([
        'workspace_id' => $this->workspace->id,
        'connector_id' => Connector::query()->where('key', 'google_calendar')->sole()->id,
        'name' => 'Main',
        'data' => ['access_token' => 'ya29-test'],
    ]);
});

/**
 * Run a Google Calendar node with the workspace's connected account.
 *
 * @param  array<string, mixed>  $config
 *
 * @return array<string, mixed>
 */
function runGoogleCalendarNode(string $type, array $config = []): array
{
    return resolve(NodeRegistry::class)->resolve($type)->execute(new NodeContext(test()->workspace->id), $config);
}

it('registers every google calendar node under its own type string', function (): void {
    $registry = resolve(NodeRegistry::class);

    $types = [
        'google_calendar_list_events' => GoogleCalendarListEventsNode::class,
        'google_calendar_create_event' => GoogleCalendarCreateEventNode::class,
        'google_calendar_delete_event' => GoogleCalendarDeleteEventNode::class,
    ];

    foreach ($types as $type => $class) {
        expect($registry->has($type))->toBeTrue();
        $node = $registry->resolve($type);
        expect($node)->toBeInstanceOf($class)
            ->and(AsNode::of($node::class)?->category)->toBe('google_calendar');
    }
});

it('lists events defaulting to the primary calendar', function (): void {
    Http::fake(['www.googleapis.com/calendar/*' => Http::response(['items' => []])]);

    runGoogleCalendarNode('google_calendar_list_events', ['max_results' => 5]);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/calendar/v3/calendars/primary/events')
        && $request['maxResults'] == 5
        && $request->hasHeader('Authorization', 'Bearer ya29-test'));
});

it('creates an event on the given calendar', function (): void {
    Http::fake(['www.googleapis.com/calendar/*' => Http::response(['id' => 'e1'])]);

    $output = runGoogleCalendarNode('google_calendar_create_event', [
        'calendar_id' => 'team@example.com',
        'summary' => 'Standup',
        'start_at' => '2026-01-01T09:00:00Z',
        'end_at' => '2026-01-01T09:15:00Z',
    ]);

    expect($output)->toBe(['id' => 'e1']);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/calendars/team%40example.com/events')
        && $request['summary'] === 'Standup'
        && $request['start']['dateTime'] === '2026-01-01T09:00:00Z');
});

it('deletes an event by id', function (): void {
    Http::fake(['www.googleapis.com/calendar/*' => Http::response('', 204)]);

    $output = runGoogleCalendarNode('google_calendar_delete_event', ['event_id' => 'e1']);

    expect($output)->toBe([]);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE' && str_contains($request->url(), '/calendars/primary/events/e1'));
});

it('throws when calendar answers a non-2xx status', function (): void {
    Http::fake(['www.googleapis.com/calendar/*' => Http::response(['error' => ['message' => 'Not Found']], 404)]);

    expect(fn (): array => runGoogleCalendarNode('google_calendar_delete_event', ['event_id' => 'missing']))
        ->toThrow(RuntimeException::class, 'Not Found');
});

it('throws when no account is connected', function (): void {
    $this->credential->delete();

    expect(fn (): array => runGoogleCalendarNode('google_calendar_list_events'))->toThrow(ConnectorFailed::class, 'Connect a');
});

it('registers the new calendar nodes', function (): void {
    foreach (['get_event', 'update_event', 'list_calendars', 'quick_add_event', 'check_availability'] as $suffix) {
        expect(resolve(NodeRegistry::class)->has("google_calendar_{$suffix}"))->toBeTrue();
    }
});

it('creates an event with guests, a location, a time zone and a Meet link', function (): void {
    Http::fake(['www.googleapis.com/calendar/*' => Http::response(['id' => 'e2', 'hangoutLink' => 'https://meet.google.com/abc'])]);

    $output = runGoogleCalendarNode('google_calendar_create_event', [
        'summary' => 'Kickoff',
        'location' => 'Room 4',
        'start_at' => '2026-01-01T09:00:00',
        'end_at' => '2026-01-01T10:00:00',
        'time_zone' => 'Asia/Kolkata',
        'attendees' => 'Ada@Example.com, bob@example.com; ada@example.com',
        'add_meet' => true,
        'send_updates' => 'none',
    ]);

    expect($output['hangoutLink'])->toBe('https://meet.google.com/abc');
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'sendUpdates=none')
        && str_contains($request->url(), 'conferenceDataVersion=1')
        && $request['location'] === 'Room 4'
        && $request['start'] === ['dateTime' => '2026-01-01T09:00:00', 'timeZone' => 'Asia/Kolkata']
        && $request['attendees'] === [['email' => 'ada@example.com'], ['email' => 'bob@example.com']]
        && $request['conferenceData']['createRequest']['conferenceSolutionKey']['type'] === 'hangoutsMeet');
});

it('creates an all-day event from dates only and leaves empty fields out', function (): void {
    Http::fake(['www.googleapis.com/calendar/*' => Http::response(['id' => 'e3'])]);

    runGoogleCalendarNode('google_calendar_create_event', [
        'summary' => 'Holiday', 'description' => '', 'start_at' => '2026-12-25T00:00:00Z', 'end_at' => '2026-12-26T00:00:00Z', 'all_day' => true,
    ]);

    Http::assertSent(fn (Request $request): bool => $request['start'] === ['date' => '2026-12-25']
        && $request['end'] === ['date' => '2026-12-26']
        && ! isset($request['description'], $request['attendees'], $request['conferenceData'])
        && ! str_contains($request->url(), 'conferenceDataVersion'));
});

it('reads one event', function (): void {
    Http::fake(['www.googleapis.com/calendar/*' => Http::response(['id' => 'e1', 'summary' => 'Standup'])]);

    $output = runGoogleCalendarNode('google_calendar_get_event', ['calendar_id' => 'team@example.com', 'event_id' => 'e1']);

    expect($output['summary'])->toBe('Standup');
    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET' && str_contains($request->url(), '/calendars/team%40example.com/events/e1'));
});

it('updates only the fields that were filled in', function (): void {
    Http::fake(['www.googleapis.com/calendar/*' => Http::response(['id' => 'e1'])]);

    runGoogleCalendarNode('google_calendar_update_event', ['event_id' => 'e1', 'summary' => 'Moved', 'location' => '']);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'PATCH'
        && str_contains($request->url(), '/calendars/primary/events/e1?sendUpdates=all')
        && $request->data() === ['summary' => 'Moved']);
});

it('refuses an update that changes nothing', function (): void {
    Http::fake();

    runGoogleCalendarNode('google_calendar_update_event', ['event_id' => 'e1']);
})->throws(InvalidArgumentException::class, 'at least one field');

it('lists calendars in a flat shape', function (): void {
    Http::fake(['www.googleapis.com/calendar/*' => Http::response(['items' => [
        ['id' => 'me@example.com', 'summary' => 'Me', 'primary' => true, 'timeZone' => 'UTC', 'accessRole' => 'owner'],
        ['id' => 'team@group.calendar.google.com', 'summary' => 'Team', 'summaryOverride' => 'My team', 'accessRole' => 'reader'],
    ]])]);

    $output = runGoogleCalendarNode('google_calendar_list_calendars');

    expect($output['calendars'][0])->toBe(['id' => 'me@example.com', 'name' => 'Me', 'primary' => true, 'time_zone' => 'UTC', 'access_role' => 'owner'])
        ->and($output['calendars'][1]['name'])->toBe('My team');
});

it('quick adds an event from a sentence without a request body', function (): void {
    Http::fake(['www.googleapis.com/calendar/*' => Http::response(['id' => 'q1'])]);

    runGoogleCalendarNode('google_calendar_quick_add_event', ['text' => 'Dentist next Tuesday 3pm']);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && str_contains($request->url(), '/calendars/primary/events/quickAdd?text=Dentist+next+Tuesday+3pm')
        && $request->body() === '{}');
});

it('reports busy slots and whether everyone is free', function (): void {
    Http::fake(['www.googleapis.com/calendar/*' => Http::response(['calendars' => [
        'primary' => ['busy' => [['start' => '2026-01-01T09:00:00Z', 'end' => '2026-01-01T10:00:00Z']]],
        'bob@example.com' => ['busy' => []],
    ]])]);

    $output = runGoogleCalendarNode('google_calendar_check_availability', [
        'time_min' => '2026-01-01T08:00:00Z', 'time_max' => '2026-01-01T12:00:00Z', 'calendar_ids' => ['primary', 'bob@example.com'],
    ]);

    expect($output['is_free'])->toBeFalse()
        ->and($output['calendars']['primary']['busy'])->toHaveCount(1);
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/freeBusy') && $request['items'] === [['id' => 'primary'], ['id' => 'bob@example.com']]);
});

it('says everyone is free when nothing is busy, and checks the primary calendar by default', function (): void {
    Http::fake(['www.googleapis.com/calendar/*' => Http::response(['calendars' => ['primary' => ['busy' => []]]])]);

    $output = runGoogleCalendarNode('google_calendar_check_availability', [
        'time_min' => '2026-01-01T08:00:00Z', 'time_max' => '2026-01-01T12:00:00Z',
    ]);

    expect($output['is_free'])->toBeTrue();
    Http::assertSent(fn (Request $request): bool => $request['items'] === [['id' => 'primary']]);
});

it('tells nobody when deleting an event unless asked', function (): void {
    Http::fake(['www.googleapis.com/calendar/*' => Http::response('', 204)]);

    runGoogleCalendarNode('google_calendar_delete_event', ['event_id' => 'e1', 'send_updates' => 'all']);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'sendUpdates=all'));
});

it('registers the calendar event triggers', function (): void {
    foreach (['list_updated_events', 'list_cancelled_events', 'list_upcoming_events'] as $suffix) {
        expect(resolve(NodeRegistry::class)->has("google_calendar_{$suffix}"))->toBeTrue();
    }
});

it('reads recently changed events for the new event trigger, so one made for next year is not missed', function (): void {
    Date::setTestNow('2026-03-01 10:00:00');
    Http::fake(['www.googleapis.com/calendar/*' => Http::response(['items' => []])]);

    runGoogleCalendarNode('google_calendar_list_events', resolve(GoogleCalendarListEventsNode::class)->triggerReadConfig([]));

    Http::assertSent(fn (Request $request): bool => ! str_contains($request->url(), 'timeMin')
        && str_contains(urldecode($request->url()), 'updatedMin=2026-03-01T04:00:00+00:00')
        && str_contains($request->url(), 'orderBy=updated')
        && str_contains($request->url(), 'singleEvents=false')
        && str_contains($request->url(), 'maxResults=250'));
    Date::setTestNow();
});

it('still lists upcoming events by start time as an action', function (): void {
    Http::fake(['www.googleapis.com/calendar/*' => Http::response(['items' => []])]);

    runGoogleCalendarNode('google_calendar_list_events');

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'timeMin') && str_contains($request->url(), 'orderBy=startTime') && str_contains($request->url(), 'singleEvents=true'));
});

it('treats only events made lately as new, and never a cancelled one', function (): void {
    Date::setTestNow('2026-03-01 10:00:00');

    $items = resolve(GoogleCalendarListEventsNode::class)->triggerItems(['items' => [
        ['id' => 'fresh', 'created' => '2026-03-01T09:00:00Z'],
        ['id' => 'old-but-edited', 'created' => '2025-01-01T09:00:00Z'],
        ['id' => 'cancelled', 'created' => '2026-03-01T09:00:00Z', 'status' => 'cancelled'],
        ['id' => 'no-created-time'],
    ]], []);

    expect(array_column($items, 'id'))->toBe(['fresh', 'no-created-time']);
    Date::setTestNow();
});

it('triggers on an edit but not on the creation of an event, once per edit', function (): void {
    $node = resolve(GoogleCalendarListUpdatedEventsNode::class);

    $items = $node->triggerItems(['items' => [
        ['id' => 'just-made', 'created' => '2026-03-01T09:00:00Z', 'updated' => '2026-03-01T09:00:02Z'],
        ['id' => 'moved', 'created' => '2026-03-01T09:00:00Z', 'updated' => '2026-03-01T11:30:00Z'],
        ['id' => 'cancelled', 'status' => 'cancelled', 'created' => '2026-03-01T09:00:00Z', 'updated' => '2026-03-01T11:30:00Z'],
    ]], []);

    expect(array_column($items, 'id'))->toBe(['moved'])
        ->and($node->triggerItemId($items[0]))->toBe('moved:2026-03-01T11:30:00Z')
        ->and($node->triggerName())->toBe('Google Calendar: Event updated');
});

it('asks for changes since the window and leaves out cancelled events when listing updated ones', function (): void {
    Date::setTestNow('2026-03-01 10:00:00');
    Http::fake(['www.googleapis.com/calendar/*' => Http::response(['items' => []])]);

    runGoogleCalendarNode('google_calendar_list_updated_events', ['changed_within_minutes' => 30]);

    Http::assertSent(fn (Request $request): bool => str_contains(urldecode($request->url()), 'updatedMin=2026-03-01T09:30:00+00:00')
        && ! str_contains($request->url(), 'showDeleted')
        && ! str_contains($request->url(), 'timeMin'));
    Date::setTestNow();
});

it('lists cancelled events only, asking Google for deleted ones', function (): void {
    Http::fake(['www.googleapis.com/calendar/*' => Http::response(['items' => [
        ['id' => 'gone', 'status' => 'cancelled', 'updated' => '2026-03-01T11:00:00Z'],
        ['id' => 'alive', 'status' => 'confirmed'],
    ]])]);
    $node = resolve(GoogleCalendarListCancelledEventsNode::class);

    $output = runGoogleCalendarNode('google_calendar_list_cancelled_events');

    expect(array_column($output['items'], 'id'))->toBe(['gone'])
        ->and($node->triggerItemId($output['items'][0]))->toBe('gone:cancelled:2026-03-01T11:00:00Z')
        ->and($node->triggerName())->toBe('Google Calendar: Event cancelled');
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'showDeleted=true'));
});

describe('event starting soon', function (): void {
    beforeEach(fn () => Date::setTestNow('2026-03-01 10:00:00'));
    afterEach(fn () => Date::setTestNow());

    $event = fn (int $minutes, array $extra = []): array => ['id' => 'e'.$minutes, 'status' => 'confirmed', 'start' => ['dateTime' => now()->addMinutes($minutes)->toRfc3339String()], ...$extra];

    it('looks a day ahead and returns only events worth waking for', function () use ($event): void {
        Http::fake(['www.googleapis.com/calendar/*' => Http::response(['items' => [
            $event(30),
            $event(20, ['status' => 'cancelled']),
            ['id' => 'allday', 'status' => 'confirmed', 'start' => ['date' => '2026-03-02']],
            $event(40, ['attendees' => [['self' => true, 'responseStatus' => 'declined']]]),
            $event(50, ['attendees' => [['self' => true, 'responseStatus' => 'accepted']]]),
        ]])]);

        $output = runGoogleCalendarNode('google_calendar_list_upcoming_events');

        expect(array_column($output['items'], 'id'))->toBe(['e30', 'e50']);
        Http::assertSent(fn (Request $request): bool => str_contains(urldecode($request->url()), 'timeMax=2026-03-02T10:00:00+00:00') && str_contains($request->url(), 'singleEvents=true'));
    });

    it('can keep all-day and declined events', function () use ($event): void {
        Http::fake(['www.googleapis.com/calendar/*' => Http::response(['items' => [
            ['id' => 'allday', 'status' => 'confirmed', 'start' => ['date' => '2026-03-02']],
            $event(40, ['attendees' => [['self' => true, 'responseStatus' => 'declined']]]),
        ]])]);

        $output = runGoogleCalendarNode('google_calendar_list_upcoming_events', ['skip_all_day' => false, 'skip_declined' => false]);

        expect(array_column($output['items'], 'id'))->toBe(['allday', 'e40']);
    });

    it('starts only the events inside the lead time, including one that began a minute ago', function () use ($event): void {
        $items = resolve(GoogleCalendarListUpcomingEventsNode::class)->triggerItems(['items' => [$event(-1), $event(5), $event(10), $event(11), $event(300), $event(-10)]], ['minutes_before' => 10]);

        expect(array_column($items, 'id'))->toBe(['e-1', 'e5', 'e10']);
    });

    it('gives each occurrence one id, which changes when it is moved', function () use ($event): void {
        $node = resolve(GoogleCalendarListUpcomingEventsNode::class);

        expect($node->triggerItemId($event(5)))->toBe('e5:'.now()->addMinutes(5)->toRfc3339String())
            ->and($node->triggerItemId(['id' => 'x']))->toBe('x:');
    });

    it('adds how long is left to the payload', function () use ($event): void {
        $item = resolve(GoogleCalendarListUpcomingEventsNode::class)->expandTriggerItem(new NodeContext($this->workspace->id), [], $event(7));

        expect($item['minutes_until_start'])->toBe(7)->and($item['id'])->toBe('e7');
    });

    it('wakes at the moment the next event reaches its lead time', function () use ($event): void {
        $next = resolve(GoogleCalendarListUpcomingEventsNode::class)->nextTriggerPollAt(['items' => [$event(5), $event(25), $event(300)]], ['minutes_before' => 10]);

        // The event in 5 minutes is already inside its lead, so the next one to wake for is the one in 25.
        expect($next?->equalTo(now()->addMinutes(15)))->toBeTrue();
    });

    it('has nothing to wake for when no event is outside its lead time', function () use ($event): void {
        $node = resolve(GoogleCalendarListUpcomingEventsNode::class);

        expect($node->nextTriggerPollAt(['items' => []], []))->toBeNull()
            ->and($node->nextTriggerPollAt(['items' => [$event(3)]], ['minutes_before' => 10]))->toBeNull();
    });
});
