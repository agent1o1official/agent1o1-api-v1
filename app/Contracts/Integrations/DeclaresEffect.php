<?php

declare(strict_types=1);

namespace App\Contracts\Integrations;

use App\Enums\Integrations\ActionEffect;

/** A node that says what running it changes, so approvals can ask before risky steps. */
interface DeclaresEffect
{
    /**
     * Get what running it with these settings changes.
     *
     * @param  array<string, mixed>  $config
     */
    public function effect(array $config): ActionEffect;
}
