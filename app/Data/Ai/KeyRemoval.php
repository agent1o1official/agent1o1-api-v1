<?php

declare(strict_types=1);

namespace App\Data\Ai;

use App\Models\Ai\AiProviderCredential;
use App\Models\Ai\ModelCatalog;

/** What removing an AI provider key does: the key that takes over, else the models that stop working and those the platform's keys and credits run. */
final readonly class KeyRemoval
{
    /**
     * @param  list<ModelCatalog>  $unavailableModels
     * @param  list<ModelCatalog>  $modelsOnPlatform
     */
    public function __construct(
        public ?AiProviderCredential $replacement = null,
        public array $unavailableModels = [],
        public array $modelsOnPlatform = [],
    ) {}
}
