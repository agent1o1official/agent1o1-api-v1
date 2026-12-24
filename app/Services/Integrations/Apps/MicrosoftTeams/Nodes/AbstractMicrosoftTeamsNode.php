<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\MicrosoftTeams\Nodes;

use App\Contracts\Integrations\DeclaresEffect;
use App\Contracts\Integrations\DeclaresOutputSchema;
use App\Contracts\Integrations\Node;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\CallsApiKeyService;
use App\Services\Integrations\Nodes\Concerns\ParsesMeetingTimes;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Shared by the Microsoft Teams nodes. A Teams meeting is a calendar event
 * with a Teams link, made through Microsoft Graph as the signed-in person: the
 * attendees get an ordinary calendar invitation, and the link is in it. The
 * person signs in with Microsoft, the same way Outlook does.
 *
 * Times go to Graph in UTC and come back in UTC (the `Prefer` header asks for
 * it), so what a flow sees never depends on someone's mailbox timezone.
 */
abstract class AbstractMicrosoftTeamsNode implements DeclaresEffect, DeclaresOutputSchema, Node
{
    use CallsApiKeyService;
    use ParsesMeetingTimes;

    protected const string API_URL = 'https://graph.microsoft.com/v1.0';

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    protected function serviceName(): string
    {
        return 'Microsoft Teams';
    }

    protected function authenticate(string $key, array $headers, array $query): array
    {
        return [[...$headers, 'Authorization' => 'Bearer '.$key, 'Prefer' => 'outlook.timezone="UTC"'], $query];
    }

    /**
     * An event ID is a long opaque string; it is checked before it goes into an address.
     *
     * @param  array<string, mixed>  $config
     *
     * @throws InvalidArgumentException
     */
    protected function eventId(array $config): string
    {
        $id = trim(Cast::string($config['meeting_id'] ?? ''));

        if (preg_match('/^[A-Za-z0-9_=\-]{20,400}$/', $id) !== 1) {
            throw new InvalidArgumentException('That is not a meeting ID. Use the ID from Create Meeting or List Meetings.');
        }

        return rawurlencode($id);
    }

    /**
     * Graph's local-time text, given in UTC, as a plain ISO time with Z.
     */
    protected function asUtc(mixed $time): ?string
    {
        $text = trim(Cast::string($time));

        return $text === '' ? null : CarbonImmutable::parse($text, 'UTC')->utc()->format('Y-m-d\TH:i:s\Z');
    }

    /**
     * One Teams meeting (a calendar event), in the shape the nodes return.
     *
     * @param  array<string, mixed>  $event
     *
     * @return array<string, mixed>
     */
    protected function shapeMeeting(array $event): array
    {
        return [
            'meeting_id' => $event['id'] ?? null,
            'subject' => $event['subject'] ?? null,
            'start_time' => $this->asUtc(data_get($event, 'start.dateTime')),
            'end_time' => $this->asUtc(data_get($event, 'end.dateTime')),
            'join_url' => data_get($event, 'onlineMeeting.joinUrl'),
            'organizer' => data_get($event, 'organizer.emailAddress.address'),
            'attendees' => array_map(fn (mixed $attendee): array => [
                'name' => data_get($attendee, 'emailAddress.name'),
                'email' => data_get($attendee, 'emailAddress.address'),
                'response' => data_get($attendee, 'status.response'),
            ], (array) ($event['attendees'] ?? [])),
            'is_cancelled' => (bool) ($event['isCancelled'] ?? false),
            'calendar_link' => $event['webLink'] ?? null,
        ];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'meeting_id' => ['title' => 'Meeting ID', 'description' => 'The calendar event’s ID.'],
                'subject' => ['title' => 'Subject', 'description' => 'The meeting’s title.'],
                'start_time' => ['title' => 'Starts at', 'description' => 'When it starts (UTC).'],
                'end_time' => ['title' => 'Ends at', 'description' => 'When it ends (UTC).'],
                'join_url' => ['title' => 'Teams link', 'description' => 'The link attendees use to join.'],
                'attendees' => ['title' => 'Attendees', 'description' => 'Each: name, email and response (accepted, declined…).'],
            ],
        ];
    }
}
