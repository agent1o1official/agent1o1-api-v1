<?php

declare(strict_types=1);

namespace App\Services\Ai\Providers;

use Laravel\Ai\AiManager;
use Laravel\Ai\Providers\Provider;

/**
 * Tell whether a text provider accepts documents in a message, or only images and text.
 */
final readonly class DocumentSupport
{
    /**
     * Create a new document support instance.
     */
    public function __construct(private AiManager $ai) {}

    /**
     * Determine if the provider takes images but refuses a call that carries a document.
     */
    public function isImageOnly(?string $provider): bool
    {
        $driver = $this->ai->textProvider($provider);

        return $driver instanceof Provider && in_array($driver->driver(), config()->array('ai.image_only_drivers'), true);
    }
}
