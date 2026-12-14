<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Operations;

/** The name members see for a route: its own label, or its brand made readable, or "Standard". */
final readonly class MemberLabels
{
    /** Get it. */
    public static function for(?string $memberLabel, ?string $brand): string
    {
        if ($memberLabel !== null && trim($memberLabel) !== '') {
            return $memberLabel;
        }

        return $brand === null || trim($brand) === '' ? 'Standard' : ucwords(str_replace(['-', '_'], ' ', $brand));
    }
}
