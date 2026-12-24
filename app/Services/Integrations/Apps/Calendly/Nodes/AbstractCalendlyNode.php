<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Calendly\Nodes;

use App\Contracts\Integrations\DeclaresEffect;
use App\Contracts\Integrations\DeclaresOutputSchema;
use App\Contracts\Integrations\Node;
use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\CallsApiKeyService;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

/**
 * Shared by the Calendly nodes. A Calendly personal access token is the
 * login; almost every call needs the signed-in person's own address
 * (`users/me` says what it is), which is looked up once and kept for a few
 * minutes.
 */
abstract class AbstractCalendlyNode implements DeclaresEffect, DeclaresOutputSchema, Node
{
    use CallsApiKeyService;

    protected const string API_URL = 'https://api.calendly.com';

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    protected function serviceName(): string
    {
        return 'Calendly';
    }

    protected function authenticate(string $key, array $headers, array $query): array
    {
        return [[...$headers, 'Authorization' => 'Bearer '.$key], $query];
    }

    /**
     * The signed-in person: their Calendly address, name and timezone.
     *
     * @param  array<string, mixed>  $config
     *
     * @return array{uri: string, name: ?string, email: ?string, timezone: ?string, scheduling_url: ?string, organization: ?string}
     */
    protected function me(NodeContext $context, array $config): array
    {
        return Cache::remember('calendly:me:'.hash('sha256', $this->accessToken($context, $config)), 300, function () use ($context, $config): array {
            $user = Cast::array($this->call($context, $config, 'GET', self::API_URL.'/users/me')['resource'] ?? []);

            return [
                'uri' => Cast::string($user['uri'] ?? ''),
                'name' => Cast::string($user['name'] ?? '') ?: null,
                'email' => Cast::string($user['email'] ?? '') ?: null,
                'timezone' => Cast::string($user['timezone'] ?? '') ?: null,
                'scheduling_url' => Cast::string($user['scheduling_url'] ?? '') ?: null,
                'organization' => Cast::string($user['current_organization'] ?? '') ?: null,
            ];
        });
    }

    /**
     * The ID Calendly uses for an event or event type: the last part of its
     * address, whether the whole address or only the ID was given.
     *
     * @param  array<string, mixed>  $config
     *
     * @throws InvalidArgumentException
     */
    protected function idFrom(array $config, string $key, string $what): string
    {
        $value = trim(Cast::string($config[$key] ?? ''));
        $id = basename(rtrim(Cast::string(parse_url($value, PHP_URL_PATH)), '/')) ?: $value;

        if (preg_match('/^[A-Za-z0-9_-]{8,64}$/', $id) !== 1) {
            throw new InvalidArgumentException("That is not {$what}. Use the ID, or the whole address, from the list node.");
        }

        return $id;
    }

    /**
     * @param  array<string, mixed>  $event
     *
     * @return array<string, mixed>
     */
    protected function shapeEvent(array $event): array
    {
        return [
            'event_id' => basename(Cast::string($event['uri'] ?? '')) ?: null,
            'name' => $event['name'] ?? null,
            'status' => $event['status'] ?? null,
            'start_time' => $event['start_time'] ?? null,
            'end_time' => $event['end_time'] ?? null,
            'event_type' => isset($event['event_type']) ? basename(Cast::string($event['event_type'])) : null,
            'location' => data_get($event, 'location.location') ?? data_get($event, 'location.join_url'),
            'join_url' => data_get($event, 'location.join_url'),
            'location_type' => data_get($event, 'location.type'),
            'invitees' => data_get($event, 'invitees_counter.active'),
            'hosts' => array_values(array_filter(array_map(fn (mixed $member): string => Cast::string(data_get($member, 'user_email')), (array) (data_get($event, 'event_memberships') ?? [])))),
            'created_at' => $event['created_at'] ?? null,
            'cancel_reason' => data_get($event, 'cancellation.reason'),
        ];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'event_id' => ['title' => 'Event ID', 'description' => 'Calendly’s ID for the booked meeting.'],
                'name' => ['title' => 'Name', 'description' => 'The event type’s name, e.g. 30 Minute Meeting.'],
                'status' => ['title' => 'Status', 'description' => 'active or canceled.'],
                'start_time' => ['title' => 'Starts at', 'description' => 'When it starts (UTC).'],
                'end_time' => ['title' => 'Ends at', 'description' => 'When it ends (UTC).'],
                'join_url' => ['title' => 'Join link', 'description' => 'The video link, when the event has one.'],
                'hosts' => ['title' => 'Hosts', 'description' => 'The hosts’ email addresses.'],
            ],
        ];
    }
}
