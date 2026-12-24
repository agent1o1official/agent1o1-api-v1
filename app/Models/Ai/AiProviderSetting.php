<?php

declare(strict_types=1);

namespace App\Models\Ai;

use App\Services\Ai\Providers\AiProviderSettings;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * An admin's settings for one AI provider, over what config/byok.php says: whether keys for it may be added, and its connect app.
 */
#[Fillable(['provider', 'byok_enabled', 'connect_enabled', 'featured', 'sort_order', 'free_tier_note', 'disabled_message', 'connect_client_id', 'connect_client_secret', 'updated_by'])]
#[Hidden(['connect_client_id', 'connect_client_secret'])]
class AiProviderSetting extends Model
{
    use HasUuids;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'byok_enabled' => true,
        'connect_enabled' => null,
        'featured' => false,
        'sort_order' => null,
        'free_tier_note' => null,
        'disabled_message' => null,
        'connect_client_id' => null,
        'connect_client_secret' => null,
        'updated_by' => null,
    ];

    /** Forget the cached settings whenever they change. */
    #[Override]
    protected static function booted(): void
    {
        static::saved(AiProviderSettings::forget(...));
        static::deleted(AiProviderSettings::forget(...));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'byok_enabled' => 'boolean',
            'connect_enabled' => 'boolean',
            'featured' => 'boolean',
            'sort_order' => 'integer',
            'connect_client_id' => 'encrypted',
            'connect_client_secret' => 'encrypted',
        ];
    }
}
