<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Resend\Nodes;

use App\Contracts\Integrations\SupportsTriggerMode;
use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\ActsAsTrigger;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;

#[AsNode(type: 'resend_list_contacts', category: 'resend')]
class ResendListContactsNode extends AbstractResendNode implements SupportsTriggerMode
{
    use ActsAsTrigger;

    public function name(): string
    {
        return 'Resend: List Contacts';
    }

    public function description(): string
    {
        return 'Lists the contacts of an audience, newest first. As a trigger it starts the flow for each new contact.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['audience_id'],
            'properties' => [
                ...$this->credentialFields(),
                'audience_id' => $this->audienceField(),
                'created_after' => Field::advanced(Field::datetime('Added after')),
                'limit' => Field::integer('Max results', null, 50, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $since = filled($config['created_after'] ?? null) ? Date::parse(Cast::string($config['created_after']))->utc() : null;
        $contacts = $this->listAll($context, $config, '/audiences/'.$this->pathPart($config, 'audience_id', 'The audience').'/contacts', [], $this->limit($config, 50));

        usort($contacts, fn (array $a, array $b): int => strcmp(Cast::string($b['created_at'] ?? ''), Cast::string($a['created_at'] ?? '')));

        if ($since instanceof CarbonInterface) {
            $contacts = array_values(array_filter($contacts, fn (array $contact): bool => isset($contact['created_at']) && Date::parse(Cast::string($contact['created_at']))->greaterThanOrEqualTo($since)));
        }

        return ['contacts' => array_map($this->shapeContact(...), $contacts), 'count' => count($contacts)];
    }

    private const int TRIGGER_WINDOW_MINUTES = 360;

    protected function triggerItemsPath(): ?string
    {
        return 'contacts';
    }

    public function triggerName(): string
    {
        return 'Resend: New contact';
    }

    public function triggerDescription(): string
    {
        return 'Starts the flow when a contact is added to an audience. Instant, with a check every few minutes.';
    }

    public function triggerReadConfig(array $config): array
    {
        return [...$config, 'created_after' => now()->subMinutes(self::TRIGGER_WINDOW_MINUTES)->toIso8601String(), 'limit' => 1000];
    }

    public function triggerListsNewestFirst(): bool
    {
        return true;
    }
}
