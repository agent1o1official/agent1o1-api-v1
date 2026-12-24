<?php

declare(strict_types=1);

namespace App\Data\Orb;

use App\Enums\Integrations\ActionEffect;
use App\Models\Orb\Rule;

/** An action Orb can take that a member's rule can cover, with the rule that covers it everywhere, if any. */
final readonly class RuleTool
{
    public function __construct(
        public string $name,
        public string $description,
        public ?string $app,
        public ?string $title,
        public ActionEffect $effect,
        public bool $canAllow,
        public ?Rule $rule,
        public int $narrowerRules,
    ) {}
}
