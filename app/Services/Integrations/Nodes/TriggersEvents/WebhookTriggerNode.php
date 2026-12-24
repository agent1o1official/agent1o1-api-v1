<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes\TriggersEvents;

use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

/** Starts a workflow when a request reaches its private URL; the secret is set on the published trigger, never stored in the workflow. */
#[AsNode(type: 'webhook_trigger', category: 'triggers-events', icon: 'webhook')]
final class WebhookTriggerNode extends TriggerNode
{
    /** Get the node's name. */
    public function name(): string
    {
        return 'Webhook';
    }

    /** Describe the node. */
    public function description(): string
    {
        return 'Starts the workflow when a request is POSTed to its private URL. JSON, form and plain-text bodies are accepted, and a repeated Idempotency-Key is ignored. The URL appears once the workflow is published.';
    }

    /**
     * Get the node's settings.
     *
     * @return array<string, mixed>
     */
    public function configSchema(): array
    {
        return $this->withActivateSwitch([
            'type' => 'object',
            'properties' => [
                'authentication' => Field::select('Authentication', ['none' => 'None: anyone with the URL', 'header_token' => 'Header token', 'signature' => 'Signature (HMAC-SHA256)'], 'Header token: the sender sends your secret in a header. Signature: the sender signs the body with your secret (X-Signature-256: sha256=...).', 'none'),
                'header_name' => Field::advanced(Field::text('Token header', 'The header that carries the token, for Header token authentication.', 'X-Webhook-Token')),
                'response_mode' => Field::select('Reply', ['immediate' => 'Right away: "accepted"', 'wait' => 'Wait and respond with the result'], "Right away answers at once with the run's id when it has one. Wait holds the request until the run finishes (or the time below passes) and returns its output.", 'immediate'),
                'response_timeout_seconds' => Field::advanced(Field::integer('Longest wait (seconds)', 'Only when replying with the result. A run still going then answers 202 with its id.', 10, 1, config()->integer('triggers.max_sync_wait_seconds'))),
                'pass_headers' => Field::advanced(Field::list('Pass headers to the run', "Header names to include in the run's input under _headers, e.g. X-Order-Source. Credential headers are never passed.", 'X-Order-Source')),
                'filters' => $this->filtersField(),
            ],
        ]);
    }

    /** Get how its runs arrive. */
    protected function source(): string
    {
        return 'webhook';
    }
}
