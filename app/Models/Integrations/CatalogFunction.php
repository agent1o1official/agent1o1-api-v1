<?php

declare(strict_types=1);

namespace App\Models\Integrations;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A job an app does, such as "CRM" or "Email", that the Apps panel files apps under.
 */
#[Fillable(['slug', 'label', 'sort_order'])]
class CatalogFunction extends Model
{
    use HasUuids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }
}
