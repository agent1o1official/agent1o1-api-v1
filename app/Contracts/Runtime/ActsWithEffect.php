<?php

declare(strict_types=1);

namespace App\Contracts\Runtime;

use App\Data\Runtime\ActionPreview;
use App\Enums\Integrations\ActionEffect;

/** A tool that says what a call changes, so a host can hold risky calls for approval. A tool without it only reads. */
interface ActsWithEffect
{
    /**
     * Get what a call with these arguments changes.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function effect(array $arguments): ActionEffect;

    /**
     * Describe a call for the person deciding on it.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function preview(array $arguments): ActionPreview;
}
