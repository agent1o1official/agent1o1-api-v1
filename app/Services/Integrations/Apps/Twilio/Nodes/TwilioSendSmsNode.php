<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Twilio\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'twilio_send_sms', category: 'twilio')]
class TwilioSendSmsNode extends AbstractTwilioNode
{
    public function name(): string
    {
        return 'Twilio: Send SMS';
    }

    public function description(): string
    {
        return 'Sends a text message (or an MMS with pictures, in the US and Canada) from a Twilio number or Messaging Service.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['to'],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->senderFields(),
                'to' => Field::text('To', 'The number to text, in international format.', '+14155550199'),
                'body' => Field::textarea('Message', 'Up to 1600 characters. Needed unless you attach media.'),
                'media_urls' => Field::advanced(Field::list('Media (MMS)', 'Links to pictures or files to send with it, up to 10.', 'https://example.com/photo.jpg')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $to = $this->phone($config['to'] ?? null, 'To');
        [$from, $service] = $this->sender($config);
        $media = $this->mediaUrls($config);
        $text = Cast::string($config['body'] ?? '');

        if (trim($text) === '' && $media === []) {
            throw new InvalidArgumentException('The message needs some text or media.');
        }

        if (mb_strlen($text) > 1600) {
            throw new InvalidArgumentException('The message is over Twilio\'s limit of 1600 characters.');
        }

        return $this->shapeMessage(Cast::array($this->twilio($context, $config, 'POST', '/Messages.json', ['To' => $to, 'From' => $from, 'MessagingServiceSid' => $service, 'Body' => $text !== '' ? $text : null, 'MediaUrl' => $media ?: null])));
    }
}
