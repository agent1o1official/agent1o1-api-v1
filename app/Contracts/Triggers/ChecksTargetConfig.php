<?php

declare(strict_types=1);

namespace App\Contracts\Triggers;

/** A kind of target whose trigger settings can only be checked against the target itself, such as a place that must belong to it. */
interface ChecksTargetConfig
{
    /**
     * Get what is wrong with the settings for this target, by field.
     *
     * @param  array<array-key, mixed>  $config
     *
     * @return array<string, string>
     */
    public function configErrors(string $targetId, array $config): array;
}
