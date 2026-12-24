<?php

declare(strict_types=1);

namespace App\Data\Workflows;

/** One thing wrong with a workflow, pointed at its step and field, worded for whoever builds it, with the older technical detail. */
final readonly class ValidationIssue
{
    public function __construct(
        public string $message,
        public ?string $nodeKey = null,
        public ?string $field = null,
        public ?string $detail = null,
    ) {}

    /**
     * Place a settings issue on a step.
     *
     * @param  array{field: ?string, message: string, detail: string}  $issue
     */
    public static function forNodeConfig(string $nodeKey, array $issue): self
    {
        return new self($issue['message'], $nodeKey, $issue['field'], "Node '{$nodeKey}': {$issue['detail']}");
    }

    /** Get the technical wording, or the message. */
    public function text(): string
    {
        return $this->detail ?? $this->message;
    }

    /**
     * Get it as the API shows it.
     *
     * @return array{node_key: ?string, field: ?string, message: string}
     */
    public function toArray(): array
    {
        return ['node_key' => $this->nodeKey, 'field' => $this->field, 'message' => $this->message];
    }
}
