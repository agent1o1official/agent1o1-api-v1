<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Calendly\Nodes;

use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'calendly_list_invitees', category: 'calendly')]
class CalendlyListInviteesNode extends AbstractCalendlyNode
{
    public function name(): string
    {
        return 'Calendly: List Invitees';
    }

    public function description(): string
    {
        return 'Gets the people who booked a meeting: name, email, timezone and their answers to your booking questions.';
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['event'],
            'properties' => [
                ...$this->credentialFields(),
                'event' => Field::text('Meeting', 'The event ID, or its whole address, from List Scheduled Events.', 'a1b2c3d4-0000-0000-0000-000000000000'),
                'status' => Field::advanced(Field::select('Status', ['active' => 'Attending', 'canceled' => 'Cancelled'], null, 'active')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->idFrom($config, 'event', 'a booked meeting');
        $body = $this->call($context, $config, 'GET', self::API_URL."/scheduled_events/{$id}/invitees", query: ['status' => ($config['status'] ?? 'active') === 'canceled' ? 'canceled' : 'active', 'count' => 100]);

        $invitees = array_map(fn (mixed $invitee): array => [
            'name' => data_get($invitee, 'name'),
            'email' => data_get($invitee, 'email'),
            'status' => data_get($invitee, 'status'),
            'timezone' => data_get($invitee, 'timezone'),
            'booked_at' => data_get($invitee, 'created_at'),
            'phone' => data_get($invitee, 'text_reminder_number'),
            'answers' => collect((array) (data_get($invitee, 'questions_and_answers') ?? []))->mapWithKeys(fn (mixed $qa): array => [Cast::string(data_get($qa, 'question') ?? '') => data_get($qa, 'answer')])->all(),
            'cancel_url' => data_get($invitee, 'cancel_url'),
            'reschedule_url' => data_get($invitee, 'reschedule_url'),
            'source' => data_get($invitee, 'tracking.utm_source'),
        ], (array) ($body['collection'] ?? []));

        return ['invitees' => $invitees, 'count' => count($invitees), 'first' => $invitees[0] ?? null];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'invitees' => ['title' => 'People', 'description' => 'Each: name, email, status, timezone, booked_at, phone, answers (question to answer), cancel_url and reschedule_url.'],
                'first' => ['title' => 'First person', 'description' => 'The first invitee, handy for one-to-one meetings.'],
                'count' => ['title' => 'Count', 'description' => 'How many were returned.'],
            ],
        ];
    }
}
