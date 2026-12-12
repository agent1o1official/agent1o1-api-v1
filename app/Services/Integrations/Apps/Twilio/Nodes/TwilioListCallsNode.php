<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Twilio\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use Illuminate\Support\Facades\Date;
use InvalidArgumentException;

#[AsNode(type: 'twilio_list_calls', category: 'twilio')]
class TwilioListCallsNode extends AbstractTwilioNode
{
    public function name(): string
    {
        return 'Twilio: List Calls';
    }

    public function description(): string
    {
        return 'Lists calls made or received, newest first, optionally of one number, direction or status.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->credentialFields(),
                'to' => Field::text('To', 'Only calls to this number.', '+14155550123'),
                'from' => Field::text('From', 'Only calls from this number.', '+14155550199'),
                'direction' => Field::select('Direction', ['any' => 'Any', 'inbound' => 'Received', 'outbound' => 'Made'], null, 'any'),
                'status' => Field::select('Status', ['any' => 'Any', 'queued' => 'Queued', 'ringing' => 'Ringing', 'in-progress' => 'In progress', 'completed' => 'Completed', 'busy' => 'Busy', 'failed' => 'Failed', 'no-answer' => 'No answer', 'canceled' => 'Canceled'], null, 'any'),
                'started_after' => Field::advanced(Field::datetime('Started after', 'Only calls that started at or after this time.')),
                'limit' => Field::integer('Max results', null, 20, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $calls = $this->readCalls($context, $config);

        return ['calls' => array_map($this->shapeCall(...), $calls), 'count' => count($calls)];
    }

    /**
     * @param  array<string, mixed>  $config
     *
     * @return list<array<string, mixed>>
     *
     * @throws InvalidArgumentException
     */
    protected function readCalls(NodeContext $context, array $config): array
    {
        $direction = Cast::string($config['direction'] ?? 'any');
        $status = Cast::string($config['status'] ?? 'any');
        $limit = $this->limit($config, 20);

        $calls = $this->listAll($context, $config, '/Calls.json', 'calls', [
            'To' => filled($config['to'] ?? null) ? $this->phone($config['to'], 'To') : null,
            'From' => filled($config['from'] ?? null) ? $this->phone($config['from'], 'From') : null,
            'Status' => $status !== 'any' && $status !== '' ? $status : null,
            'StartTime>' => filled($config['started_after'] ?? null) ? Date::parse(Cast::string($config['started_after']))->utc()->toIso8601String() : null,
        ], $direction !== 'any' && $direction !== '' ? min(1000, $limit * 5) : $limit);

        // "inbound" and "outbound-api" / "outbound-dial": Twilio doesn't filter by direction.
        $calls = array_values(array_filter($calls, fn (array $call): bool => $direction === 'any' || $direction === '' || str_starts_with(Cast::string($call['direction'] ?? ''), $direction)));

        return array_slice($calls, 0, $limit);
    }
}
