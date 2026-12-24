<?php

declare(strict_types=1);

namespace App\Models\Orb;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * A label Orb files mail under, with what belongs in it; mail whose every label archives leaves the inbox.
 *
 * @property string $inbox_id
 * @property ?string $key
 * @property string $name
 * @property string $definition
 * @property bool $archives
 * @property bool $enabled
 * @property ?string $provider_label_id
 */
#[Fillable(['inbox_id', 'key', 'name', 'definition', 'color', 'archives', 'enabled', 'position', 'provider_label_id'])]
#[Table(name: 'orb_inbox_labels')]
class InboxLabel extends Model
{
    use HasUuids;

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = ['key' => null, 'color' => null, 'archives' => false, 'enabled' => true, 'position' => 0, 'provider_label_id' => null];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['archives' => 'boolean', 'enabled' => 'boolean', 'position' => 'integer'];
    }
}
