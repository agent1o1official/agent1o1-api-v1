<?php

declare(strict_types=1);

namespace App\Models\Templates;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One template in a collection, at its place.
 *
 * @property int $position
 * @property-read TemplateCollection $collection
 * @property-read Template $template
 */
#[Fillable(['collection_id', 'template_id', 'position'])]
class TemplateCollectionItem extends Model
{
    use HasUuids;

    /**
     * Get the collection.
     *
     * @return BelongsTo<TemplateCollection, $this>
     */
    public function collection(): BelongsTo
    {
        return $this->belongsTo(TemplateCollection::class, 'collection_id');
    }

    /**
     * Get the template.
     *
     * @return BelongsTo<Template, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(Template::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['position' => 'integer'];
    }
}
