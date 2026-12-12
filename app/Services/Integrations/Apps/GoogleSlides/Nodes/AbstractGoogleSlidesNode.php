<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleSlides\Nodes;

use App\Contracts\Integrations\DeclaresEffect;
use App\Contracts\Integrations\Node;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\CallsGoogleJsonApi;
use App\Services\Integrations\Nodes\Field;

/**
 * Shared request handling for the Google Slides node family.
 */
abstract class AbstractGoogleSlidesNode implements DeclaresEffect, Node
{
    use CallsGoogleJsonApi;

    protected function baseUrl(): string
    {
        return 'https://slides.googleapis.com/v1';
    }

    protected function appName(): string
    {
        return 'Google Slides';
    }

    /**
     * @return array<string, mixed>
     */
    protected function presentationField(): array
    {
        return Field::dynamic('Presentation', 'google_slides.presentations', 'Pick a presentation, or enter its ID from the URL.', '1AbCdEfGhIjKlMnOp');
    }

    /**
     * `/presentations/{id}`, with the ID URL-encoded.
     *
     * @param  array<string, mixed>  $config
     */
    protected function presentationPath(array $config): string
    {
        return '/presentations/'.rawurlencode(Cast::string($config['presentation_id']));
    }
}
