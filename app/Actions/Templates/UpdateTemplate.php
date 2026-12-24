<?php

declare(strict_types=1);

namespace App\Actions\Templates;

use App\Models\Templates\Template;

/** Rename or re-describe a template. */
final readonly class UpdateTemplate
{
    /**
     * Save the changes; a blank name keeps the one it has.
     *
     * @param  array{name?: ?string, description?: ?string, category?: ?string, icon?: ?string, color?: ?string}  $changes
     */
    public function handle(Template $template, array $changes): Template
    {
        $template->update(array_filter($changes, fn (mixed $value, string $key): bool => $key !== 'name' || filled($value), ARRAY_FILTER_USE_BOTH));

        return $template;
    }
}
