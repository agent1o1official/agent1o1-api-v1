<?php

declare(strict_types=1);

namespace App\Data\Integrations;

use App\Contracts\Integrations\DeclaresOutputSchema;
use App\Contracts\Integrations\Node;
use App\Services\Integrations\Nodes\Concerns\UsesConnectedAccount;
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
    ) {}

    /** Describe a node. */
    public static function fromNode(AsNode $attribute, Node $node): self
    {
        return new self(
            type: $attribute->type,
            category: $attribute->category,
            name: $node->name(),
            description: $node->description(),
            configSchema: $node->configSchema(),
            outputSchema: $node instanceof DeclaresOutputSchema ? $node->outputSchema() : null,
            icon: $attribute->icon,
            requiresConnector: in_array(UsesConnectedAccount::class, class_uses_recursive($node), true),
        );
    }
}
