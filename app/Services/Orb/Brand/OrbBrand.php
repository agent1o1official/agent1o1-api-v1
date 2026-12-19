<?php

declare(strict_types=1);

namespace App\Services\Orb\Brand;

use App\Services\Integrations\Nodes\Cast;

/**
 * Orb's name, look and voice switch as the apps see them, read from config so a rename needs no new frontend.
 */
final class OrbBrand
{
    /**
     * Get the brand for the apps.
     *
     * @return array<string, mixed>
     */
    public static function toArray(): array
    {
        return [
            'name' => config()->string('orb.name'),
            ...Cast::array(config('orb.brand')),
            'features' => ['voice' => self::hasVoice()],
        ];
    }

    /** Determine whether members may talk to Orb: switched on and a transcription provider set. */
    public static function hasVoice(): bool
    {
        return config()->boolean('orb.voice') && filled(config('ai.default_for_transcription'));
    }
}
