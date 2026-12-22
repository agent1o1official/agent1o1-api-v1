<?php

declare(strict_types=1);

namespace App\Data\Integrations;

use App\Contracts\Integrations\DeclaresOutputSchema;
use App\Contracts\Integrations\Node;
use App\Contracts\Integrations\SupportsTriggerMode;
use App\Services\Integrations\Nodes\Concerns\UsesConnectedAccount;
use App\Services\Integrations\Nodes\TriggersEvents\AppTriggerFields;
use App\Services\Integrations\Nodes\TriggersEvents\TriggerNode;
use App\Services\Integrations\Registry\AsNode;

/** What the catalogue shows about a node, without running it. */
final readonly class NodeDescriptor
{
    /**
     * @param  array<string, mixed>  $configSchema
     * @param  ?array<string, mixed>  $outputSchema
     */
    public function __construct(
        public string $type,
        public string $category,
        public string $name,
        public string $description,
        public array $configSchema,
        public ?array $outputSchema = null,
        public ?string $icon = null,
        public bool $requiresConnector = false,
        public bool $isTriggerNode = false,
        public bool $supportsTriggerMode = false,
        public bool $listed = true,
        public ?string $triggerName = null,
        public ?string $triggerDescription = null,
    ) {}

    /** Describe a node. */
    public static function fromNode(AsNode $attribute, Node $node): self
    {
        return new self(
            type: $attribute->type,
            category: $attribute->category,
            name: $node->name(),
            description: $node->description(),
            configSchema: $node instanceof SupportsTriggerMode ? AppTriggerFields::addTo($node->configSchema(), $node->triggerPollMinutes()) : $node->configSchema(),
            outputSchema: $node instanceof DeclaresOutputSchema ? $node->outputSchema() : null,
            icon: $attribute->icon,
            requiresConnector: in_array(UsesConnectedAccount::class, class_uses_recursive($node), true),
            isTriggerNode: $node instanceof TriggerNode,
            supportsTriggerMode: $node instanceof SupportsTriggerMode,
            listed: $attribute->listed,
            triggerName: $node instanceof SupportsTriggerMode ? $node->triggerName() : null,
            triggerDescription: $node instanceof SupportsTriggerMode ? $node->triggerDescription() : null,
        );
    }
}
