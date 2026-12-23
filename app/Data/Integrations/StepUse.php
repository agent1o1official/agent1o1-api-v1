<?php

declare(strict_types=1);

namespace App\Data\Integrations;

/** A workflow whose steps use an app, an account or a secret: how many do, how many of an app's pick no account, and whether the published version has any. */
final readonly class StepUse
{
    public function __construct(
        public string $id,
        public string $name,
        public int $count,
        public bool $isLive,
        public ?int $withoutAccount = null,
    ) {}
}
