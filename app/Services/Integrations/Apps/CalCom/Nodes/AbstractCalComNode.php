<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\CalCom\Nodes;

use App\Contracts\Integrations\DeclaresEffect;
use App\Contracts\Integrations\DeclaresOutputSchema;
use App\Contracts\Integrations\Node;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\CallsApiKeyService;
use App\Services\Integrations\Nodes\Concerns\ParsesMeetingTimes;
use InvalidArgumentException;

/**
 * Shared by the Cal.com nodes. The API key is the login, sent as a bearer
 * token. Cal.com versions each part of its API separately, with a
 * `cal-api-version` header, so every node names the version it was written
 * against.
 */
abstract class AbstractCalComNode implements DeclaresEffect, DeclaresOutputSchema, Node
{
    use CallsApiKeyService;
    use ParsesMeetingTimes;

    protected const string API_URL = 'https://api.cal.com/v2';

    protected const string BOOKINGS_VERSION = '2024-08-13';

    protected const string EVENT_TYPES_VERSION = '2024-06-14';

    protected const string SLOTS_VERSION = '2024-09-04';

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    protected function serviceName(): string
    {
        return 'Cal.com';
    }

    protected function authenticate(string $key, array $headers, array $query): array
    {
        return [[...$headers, 'Authorization' => 'Bearer '.$key], $query];
    }

    /**
     * @return array<string, string>
     */
    protected function version(string $version): array
    {
        return ['cal-api-version' => $version];
    }

    /**
     * @param  array<string, mixed>  $config
     *
     * @throws InvalidArgumentException
     */
    protected function eventTypeId(array $config): int
    {
        $id = $config['event_type_id'] ?? null;

        if (! is_numeric($id) || Cast::int($id) < 1) {
            throw new InvalidArgumentException('Give the meeting type’s number, from List Event Types.');
        }

        return Cast::int($id);
    }

    /**
     * @param  array<string, mixed>  $booking
     *
     * @return array<string, mixed>
     */
    protected function shapeBooking(array $booking): array
    {
        return [
            'booking_id' => $booking['uid'] ?? null,
            'title' => $booking['title'] ?? null,
            'status' => $booking['status'] ?? null,
            'start_time' => $booking['start'] ?? null,
            'end_time' => $booking['end'] ?? null,
            'duration' => $booking['duration'] ?? null,
            'meeting_url' => $booking['meetingUrl'] ?? $booking['location'] ?? null,
            'event_type_id' => data_get($booking, 'eventTypeId') ?? data_get($booking, 'eventType.id'),
            'attendees' => array_map(fn (mixed $attendee): array => ['name' => data_get($attendee, 'name'), 'email' => data_get($attendee, 'email'), 'timezone' => data_get($attendee, 'timeZone')], (array) (data_get($booking, 'attendees') ?? [])),
            'hosts' => array_values(array_filter(array_map(fn (mixed $host): string => Cast::string(data_get($host, 'email') ?? data_get($host, 'name')), (array) (data_get($booking, 'hosts') ?? [])))),
            'created_at' => $booking['createdAt'] ?? null,
            'cancel_reason' => $booking['cancellationReason'] ?? null,
        ];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'booking_id' => ['title' => 'Booking ID', 'description' => 'Cal.com’s ID for the booking.'],
                'title' => ['title' => 'Title', 'description' => 'The booking’s title.'],
                'status' => ['title' => 'Status', 'description' => 'accepted, pending, cancelled, rejected…'],
                'start_time' => ['title' => 'Starts at', 'description' => 'When it starts (UTC).'],
                'end_time' => ['title' => 'Ends at', 'description' => 'When it ends (UTC).'],
                'meeting_url' => ['title' => 'Meeting link', 'description' => 'Where the meeting happens.'],
                'attendees' => ['title' => 'Attendees', 'description' => 'Each: name, email and timezone.'],
            ],
        ];
    }
}
