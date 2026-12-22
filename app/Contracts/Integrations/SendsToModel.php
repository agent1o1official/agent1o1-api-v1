<?php

declare(strict_types=1);

namespace App\Contracts\Integrations;

/** A node whose settings are read by a model, so they may never hold a secret. */
interface SendsToModel
{
    public const string REFUSAL = "Secrets can't be used in an AI or Agent step, since its settings are sent to a model. Remove the secret reference.";
}
