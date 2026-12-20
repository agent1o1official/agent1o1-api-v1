<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Twilio\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'twilio_list_phone_numbers', category: 'twilio')]
class TwilioListPhoneNumbersNode extends AbstractTwilioNode
{
    public function name(): string
    {
        return 'Twilio: List Phone Numbers';
    }

    public function description(): string
    {
        return 'Lists the phone numbers of the account, with what each can do and where it sends messages.';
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
                'limit' => Field::integer('Max results', null, 50, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $numbers = $this->listAll($context, $config, '/IncomingPhoneNumbers.json', 'incoming_phone_numbers', [], $this->limit($config, 50));

        return ['numbers' => array_map(fn (array $number): array => [
            'sid' => $number['sid'] ?? null,
            'phone_number' => $number['phone_number'] ?? null,
            'friendly_name' => $number['friendly_name'] ?? null,
            'can_sms' => data_get($number, 'capabilities.sms') ?? false,
            'can_mms' => data_get($number, 'capabilities.mms') ?? false,
            'can_voice' => data_get($number, 'capabilities.voice') ?? false,
            'sms_url' => ($number['sms_url'] ?? '') !== '' ? $number['sms_url'] : null,
            'voice_url' => ($number['voice_url'] ?? '') !== '' ? $number['voice_url'] : null,
            'date_created' => $this->date($number['date_created'] ?? null),
        ], $numbers), 'count' => count($numbers)];
    }
}
