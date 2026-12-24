<?php

declare(strict_types=1);

namespace App\Services\Integrations\Registry;

use App\Contracts\Integrations\Node;
use App\Contracts\Integrations\OptionsSource;
use App\Data\Integrations\NodeDescriptor;
use InvalidArgumentException;

/**
 * Every node that can run, by type: workflows place them as steps and agents use them as tools.
 *
 * Nodes are found once, and built only when described or run.
 */
final class NodeRegistry
{
    /** @var ?array<string, class-string<Node>> */
    private ?array $nodes = null;

    /** @var array<string, NodeDescriptor> */
    private array $descriptors = [];

    /** @var array<string, class-string<OptionsSource>> */
    private array $optionSources = [];

    public function __construct(
        private readonly NodeDiscovery $discovery,
    ) {}

    /**
     * Add a node by hand, on top of the ones found.
     *
     * @param  class-string<Node>  $class
     */
    public function register(string $class): void
    {
        $attribute = AsNode::of($class) ?? throw new InvalidArgumentException("Node [{$class}] has no AsNode attribute.");

        $this->nodes = [...$this->nodes(), $attribute->type => $class];
        unset($this->descriptors[$attribute->type]);
    }

    /**
     * Add an options source by hand, for one that lives outside the Integrations folders.
     *
     * @param  class-string<OptionsSource>  $class
     */
    public function registerOptions(string $class): void
    {
        $instance = resolve($class);

        if (! $instance instanceof OptionsSource) {
            throw new InvalidArgumentException("[{$class}] is not an options source.");
        }

        foreach ($instance->sources() as $source) {
            $this->optionSources[$source] = $class;
        }
    }

    /**
     * Get the options sources added by hand.
     *
     * @return array<string, class-string<OptionsSource>>
     */
    public function optionSources(): array
    {
        return $this->optionSources;
    }

    /** Determine whether a type can run. */
    public function has(string $type): bool
    {
        return isset($this->nodes()[$type]);
    }

    /**
     * Build the node for a type.
     *
     * @throws InvalidArgumentException when no node has the type
     */
    public function resolve(string $type): Node
    {
        $class = $this->nodes()[$type] ?? throw new InvalidArgumentException("No node is registered for type [{$type}].");

        $node = resolve($class);

        return $node instanceof Node ? $node : throw new InvalidArgumentException("[{$class}] is not a node.");
    }

    /** Describe a type, or get null when no node has it. */
    public function descriptor(string $type): ?NodeDescriptor
    {
        $class = $this->nodes()[$type] ?? null;

        if ($class === null) {
            return null;
        }

        return $this->descriptors[$type] ??= NodeDescriptor::fromNode(AsNode::of($class) ?? throw new InvalidArgumentException("Node [{$class}] has no AsNode attribute."), $this->resolve($type));
    }

    /**
     * Describe every node.
     *
     * @return list<NodeDescriptor>
     */
    public function descriptors(): array
    {
        $descriptors = [];

        foreach (array_keys($this->nodes()) as $type) {
            $descriptors[] = $this->descriptor($type) ?? throw new InvalidArgumentException("No node is registered for type [{$type}].");
        }

        return $descriptors;
    }

    /**
     * Get every node type, mapped to its class.
     *
     * @return array<string, class-string<Node>>
     */
    public function nodes(): array
    {
        return $this->nodes ??= $this->discovery->nodes();
    }
}
