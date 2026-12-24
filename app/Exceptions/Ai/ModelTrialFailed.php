<?php

declare(strict_types=1);

namespace App\Exceptions\Ai;

use App\Exceptions\ApiException;
use App\Models\Ai\ModelCatalog;

/** Thrown when trying a model from the model picker gets no answer. */
final class ModelTrialFailed extends ApiException
{
    private function __construct(string $message, private readonly int $httpStatus)
    {
        parent::__construct($message);
    }

    /** Make the error for a model the workspace doesn't offer, or its plan doesn't include. */
    public static function notAllowed(): self
    {
        return new self("This model isn't allowed in this workspace.", 422);
    }

    /** Make the error for a model whose providers are all busy. */
    public static function busy(ModelCatalog $model): self
    {
        return new self("{$model->display_name} is busy or rate-limited right now. Try again in a moment.", 503);
    }

    /** Make the error for a workspace key the provider rejected. */
    public static function keyRejected(string $providerLabel): self
    {
        return new self("{$providerLabel} rejected your key: it may have expired or been revoked. Replace it in Settings → AI Providers.", 422);
    }

    /** Make the error for a model that failed to answer. */
    public static function noAnswer(ModelCatalog $model): self
    {
        return new self("{$model->display_name} didn't answer. Try again, or pick another model.", 502);
    }

    /** Get the HTTP status. */
    public function status(): int
    {
        return $this->httpStatus;
    }
}
