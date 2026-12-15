<?php

declare(strict_types=1);

namespace App\Services\Orb\Meetings;

use App\Data\Integrations\NodeContext;
use App\Data\Orb\Meeting;
use App\Models\Auth\User;
use App\Models\Integrations\ConnectorCredential;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\NodeRegistry;
use App\Services\Orb\Capabilities\AppCapabilities;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Read the member's next meetings from Google Calendar, or Outlook when that is what they connected.
 *
 * Events with nobody else in them, all-day ones and cancelled ones are not
 * meetings. One is external when a guest's address is on another domain, or
 * on a personal mail service.
 */
final readonly class UpcomingMeetings
{
    private const array PERSONAL_DOMAINS = ['gmail.com', 'googlemail.com', 'outlook.com', 'hotmail.com', 'live.com', 'yahoo.com', 'icloud.com', 'me.com', 'proton.me', 'protonmail.com'];

    public function __construct(private AppCapabilities $apps, private NodeRegistry $nodes) {}

    /** Determine whether the member has a calendar to read. */
    public function isConnected(string $workspaceId, User $user): bool
    {
        return $this->apps->accountFor($workspaceId, $user->id, ['google_calendar', 'outlook']) instanceof ConnectorCredential;
    }

    /**
     * Get the meetings starting before a moment, soonest first.
     *
     * @return list<Meeting>
     */
    public function until(string $workspaceId, User $user, CarbonImmutable $until): array
    {
        $account = $this->apps->accountFor($workspaceId, $user->id, ['google_calendar', 'outlook']);

        if (! $account instanceof ConnectorCredential) {
            return [];
        }

        $events = $account->connector->key === 'outlook' ? $this->outlook($workspaceId, $user, $account, $until) : $this->google($workspaceId, $user, $account);
        $meetings = [];

        foreach ($events as $event) {
            $meeting = $this->meeting($event, Str::lower($user->email));

            if ($meeting instanceof Meeting && $meeting->startsAt->isFuture() && $meeting->startsAt->lte($until)) {
                $meetings[] = $meeting;
            }
        }

        usort($meetings, fn (Meeting $a, Meeting $b): int => $a->startsAt <=> $b->startsAt);

        return $meetings;
    }

    /**
     * Read Google Calendar.
     *
     * @return list<array<string, mixed>>
     */
    private function google(string $workspaceId, User $user, ConnectorCredential $account): array
    {
        $result = $this->nodes->resolve('google_calendar_list_events')->execute(new NodeContext($workspaceId, $user->id), ['credential_id' => $account->id, 'time_min' => now()->toRfc3339String(), 'max_results' => 50]);

        return Cast::rows($result['items'] ?? []);
    }

    /**
     * Read Outlook, in Google Calendar's shape.
     *
     * @return list<array<string, mixed>>
     */
    private function outlook(string $workspaceId, User $user, ConnectorCredential $account, CarbonImmutable $until): array
    {
        $result = $this->nodes->resolve('outlook_list_events')->execute(new NodeContext($workspaceId, $user->id), ['credential_id' => $account->id, 'time_min' => now()->toIso8601String(), 'time_max' => $until->toIso8601String(), 'max_results' => 50]);
        $utc = fn (mixed $time): ?string => is_string($time) && $time !== '' ? CarbonImmutable::parse($time, 'UTC')->toIso8601String() : null;

        return array_map(fn (array $event): array => [
            'id' => $event['id'] ?? null,
            'status' => ($event['isCancelled'] ?? false) === true ? 'cancelled' : 'confirmed',
            'summary' => $event['subject'] ?? null,
            'description' => $event['bodyPreview'] ?? null,
            'htmlLink' => $event['webLink'] ?? null,
            'start' => ['dateTime' => ($event['isAllDay'] ?? false) === true ? null : $utc(data_get($event, 'start.dateTime'))],
            'end' => ['dateTime' => $utc(data_get($event, 'end.dateTime'))],
            'attendees' => array_map(fn (array $guest): array => ['email' => data_get($guest, 'emailAddress.address'), 'displayName' => data_get($guest, 'emailAddress.name'), 'resource' => ($guest['type'] ?? null) === 'resource'], Cast::rows($event['attendees'] ?? [])),
        ], Cast::rows($result['value'] ?? []));
    }

    /**
     * Read one event, or null when it isn't a meeting.
     *
     * @param  array<string, mixed>  $event
     */
    private function meeting(array $event, string $own): ?Meeting
    {
        $start = data_get($event, 'start.dateTime');

        if (! is_string($start) || ($event['status'] ?? 'confirmed') === 'cancelled') {
            return null;
        }

        $guests = [];

        foreach (Cast::rows($event['attendees'] ?? []) as $attendee) {
            $email = Str::lower(Cast::string($attendee['email'] ?? ''));

            if ($email !== '' && $email !== $own && ($attendee['self'] ?? false) !== true && ($attendee['resource'] ?? false) !== true) {
                $guests[] = ['email' => $email, 'name' => is_string($attendee['displayName'] ?? null) ? $attendee['displayName'] : null];
            }
        }

        if ($guests === []) {
            return null;
        }

        $end = data_get($event, 'end.dateTime');
        $notes = trim(strip_tags(Cast::string($event['description'] ?? '')));
        $domain = Str::after($own, '@');
        $outside = array_filter($guests, fn (array $guest): bool => Str::after($guest['email'], '@') !== $domain || in_array($domain, self::PERSONAL_DOMAINS, true));

        return new Meeting(
            Cast::string($event['id'] ?? ''),
            Str::limit(Cast::string($event['summary'] ?? 'Untitled meeting'), 250),
            CarbonImmutable::parse($start)->utc(),
            is_string($end) ? CarbonImmutable::parse($end)->utc() : null,
            $guests,
            $outside !== [],
            $notes === '' ? null : Str::limit($notes, 2000),
            is_string($event['htmlLink'] ?? null) ? $event['htmlLink'] : null,
        );
    }
}
