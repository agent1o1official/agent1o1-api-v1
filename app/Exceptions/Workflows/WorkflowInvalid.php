<?php

declare(strict_types=1);

namespace App\Exceptions\Workflows;

use App\Data\Workflows\ValidationIssue;
use App\Exceptions\ApiException;

/** Thrown when a workflow graph can't be saved or published as it is, saying how much needs fixing and where. */
final class WorkflowInvalid extends ApiException
{
    /**
     * @param  list<ValidationIssue>  $issues
     */
    public function __construct(public readonly array $issues)
    {
        parent::__construct(count($issues) === 1
            ? 'One thing needs fixing before this workflow can run.'
            : count($issues).' things need fixing before this workflow can run.');
    }

    /** Get the HTTP status. */
    public function status(): int
    {
        return 422;
    }

    /**
     * Get each problem in the older wording, and pointed at its step and field.
     *
     * @return array{graph: list<string>, issues: list<array{node_key: ?string, field: ?string, message: string}>}
     */
    public function errors(): array
    {
        return [
            'graph' => array_map(fn (ValidationIssue $issue): string => $issue->text(), $this->issues),
            'issues' => array_map(fn (ValidationIssue $issue): array => $issue->toArray(), $this->issues),
        ];
    }
}
