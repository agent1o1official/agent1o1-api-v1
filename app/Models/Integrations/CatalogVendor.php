<?php

declare(strict_types=1);

namespace App\Models\Integrations;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A company that makes apps, such as Google, that the Apps panel groups by.
 */
#[Fillable(['slug', 'label', 'sort_order'])]
class CatalogVendor extends Model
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
