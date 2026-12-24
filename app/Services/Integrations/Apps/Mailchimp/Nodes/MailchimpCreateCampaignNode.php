<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailchimp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'mailchimp_create_campaign', category: 'mailchimp')]
class MailchimpCreateCampaignNode extends AbstractMailchimpNode
{
    public function name(): string
    {
        return 'Mailchimp: Create Campaign';
    }

    public function description(): string
    {
        return 'Creates a regular email campaign (a draft) to an audience, optionally to a tag or segment. Set its content next, then send or schedule it.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['list_id', 'subject', 'from_name', 'reply_to'],
            'properties' => [
                ...$this->credentialFields(),
                'list_id' => $this->audienceField(),
                'subject' => Field::text('Subject line', null, 'March news'),
                'preview_text' => Field::advanced(Field::text('Preview text', 'The line shown after the subject in the inbox.')),
                'title' => Field::text('Internal title', 'Only you see it. Defaults to the subject.'),
                'from_name' => Field::text('From name', null, 'Acme'),
                'reply_to' => Field::text('Reply-to email', null, 'hello@acme.com'),
                'segment_id' => Field::advanced(Field::dynamic('Only send to a segment or tag', 'mailchimp.segments', null, 'VIP customers', dependsOn: ['list_id'])),
                'template_id' => Field::advanced(Field::dynamic('Template', 'mailchimp.templates', null, 'Newsletter')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $subject = $this->requiredString($config, 'subject', 'The subject line');
        $segment = $config['segment_id'] ?? null;

        $campaign = (array) $this->mailchimp($context, $config, 'POST', '/campaigns', [
            'type' => 'regular',
            'recipients' => array_filter(['list_id' => $this->listId($config), 'segment_opts' => is_numeric($segment) ? ['saved_segment_id' => Cast::int($segment)] : null], fn (mixed $value): bool => $value !== null),
            'settings' => array_filter([
                'subject_line' => $subject,
                'preview_text' => filled($config['preview_text'] ?? null) ? Cast::string($config['preview_text']) : null,
                'title' => filled($config['title'] ?? null) ? Cast::string($config['title']) : $subject,
                'from_name' => $this->requiredString($config, 'from_name', 'The From name'),
                'reply_to' => $this->email($config, 'reply_to'),
                'template_id' => is_numeric($config['template_id'] ?? null) ? Cast::int($config['template_id']) : null,
            ], fn (mixed $value): bool => $value !== null),
        ]);

        return $this->shapeCampaign(Cast::array($campaign));
    }
}
