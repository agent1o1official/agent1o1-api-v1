<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Twilio\Nodes;

use App\Contracts\Integrations\SupportsTriggerMode;
use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\ActsAsTrigger;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

/**
 * "Message failed". Reads recently sent messages every two minutes and keeps the
 * ones Twilio could not deliver (failed, or undelivered to the phone). Twilio
 * only reports that after the send, so a message becomes an item when its status
 * turns to failed or undelivered.
 */
#[AsNode(type: 'twilio_list_failed_messages', category: 'twilio')]
class TwilioListFailedMessagesNode extends TwilioListMessagesNode implements SupportsTriggerMode
{
    use ActsAsTrigger;

    public function name(): string
    {
        return 'Twilio: List Failed Messages';
    }

    public function description(): string
    {
        return 'Lists the messages sent from the account that Twilio could not deliver, newest first. As a trigger it starts the flow for each message that fails.';
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->credentialFields(),
                'from' => Field::dynamic('Sent from', 'twilio.numbers', 'Only messages sent from this number. Leave empty for every number.', '+14155550123'),
                'limit' => Field::integer('Max results', null, 20, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $limit = $this->limit($config, 20);
        $failed = [];

        foreach (['failed', 'undelivered'] as $status) {
            array_push($failed, ...$this->readMessages($context, [...$config, 'to' => null, 'direction' => 'outbound', 'status' => $status, 'limit' => $limit]));
        }

        usort($failed, fn (array $a, array $b): int => Cast::int(strtotime(Cast::string($b['date_created'] ?? ''))) <=> Cast::int(strtotime(Cast::string($a['date_created'] ?? ''))));
        $messages = array_map($this->shapeMessage(...), Cast::rows(array_slice($failed, 0, $limit)));

        return ['messages' => $messages, 'count' => count($messages)];
    }

    protected function triggerItemsPath(): ?string
    {
        return 'messages';
    }

    public function triggerItemId(array $item): string
    {
        return Cast::string($item['sid'] ?? '');
    }

    public function triggerName(): string
    {
        return 'Twilio: Message failed';
    }

    public function triggerDescription(): string
    {
        return 'Starts the flow when a message sent from the account fails or is not delivered.';
    }

    public function triggerReadConfig(array $config): array
    {
        return [...$config, 'limit' => 100];
    }

    public function triggerPollMinutes(): int
    {
        return 2;
    }

    public function triggerListsNewestFirst(): bool
    {
        return true;
    }
}
