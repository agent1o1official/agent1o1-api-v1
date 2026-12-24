<?php

declare(strict_types=1);

namespace App\Exceptions\Ai;

use App\Enums\Ai\ModelSourceUnavailable;
use App\Exceptions\ApiException;
use App\Models\Ai\ModelCatalog;
use App\Models\Billing\Plan;

/**
 * Thrown when no key or provider may serve a model call, with a code the frontend can act on.
 */
final class ModelUnavailable extends ApiException
{
    /**
     * @param  array<string, mixed>  $details
     */
    private function __construct(string $message, public readonly string $reason, private readonly int $httpStatus = 422, private readonly array $details = [])
    {
        parent::__construct($message);
    }

    /**
     * Make the error for a workspace that runs only on its own keys, none of which covers the model.
     *
     * @param  list<string>  $providerLabels
     */
    public static function ownKeyRequired(array $providerLabels): self
    {
        $hint = $providerLabels === []
            ? 'None of the providers this model runs on accepts a workspace key, so pick another model.'
            : 'Add a key for '.implode(' or ', $providerLabels).' in Settings → AI Providers, or pick another model.';

        return new self("This workspace only runs AI on its own provider keys, and none of them covers this model. {$hint}", 'own_key_required');
    }

    /** Make the error for a model whose providers are all at their request limit. */
    public static function busy(int $retryAfterSeconds): self
    {
        return new self('This model is busy right now. Try again in a moment, or pick another model.', 'model_busy', 429, ['retry_after' => max(1, $retryAfterSeconds)]);
    }

    /**
     * Make the error for a model none of whose providers has a key.
     *
     * @param  list<string>  $providers
     */
    public static function notSetUp(array $providers): self
    {
        return new self("This model isn't set up yet: none of the providers it runs on has a key. Pick another model, or ask an admin to add a provider key.", 'model_not_set_up', details: ['providers' => $providers]);
    }

    /** Make the error for a model whose providers are paused. */
    public static function paused(): self
    {
        return new self('This model is temporarily unavailable. Try again later, or pick another model.', 'provider_paused');
    }

    /** Make the error for a model whose prices aren't verified, while prices are enforced. */
    public static function priceUnverified(): self
    {
        return new self('This model is not available yet. Pick another model, or add your own API key for it.', 'model_price_unverified');
    }

    /** Make the error for a source the workspace insists on that can't serve. */
    public static function sourceUnavailable(string $label, ModelSourceUnavailable $reason): self
    {
        return new self("{$label} can't run this model right now: {$reason->message()} Pick another source, or switch the model to Automatic.", 'model_source_unavailable', details: ['source_reason' => $reason->value]);
    }

    /** Make the error for a model the workspace's plan doesn't include. */
    public static function notOnPlan(ModelCatalog $model, Plan $requiredPlan): self
    {
        return new self("{$model->display_name} needs the {$requiredPlan->name} plan or higher. Upgrade your plan to keep using it, or pick another model.", 'model_not_on_plan', 402, ['required_plan' => $requiredPlan->slug]);
    }

    /** Get the HTTP status. */
    public function status(): int
    {
        return $this->httpStatus;
    }

    /**
     * Tell a client when a busy model is worth trying again.
     *
     * @return array<string, string>
     */
    public function headers(): array
    {
        $retryAfter = $this->details['retry_after'] ?? null;

        return is_int($retryAfter) ? ['Retry-After' => (string) $retryAfter] : [];
    }

    /**
     * Get the reason code and details.
     *
     * @return array<string, mixed>
     */
    public function errors(): array
    {
        return ['code' => $this->reason, ...$this->details];
    }
}
