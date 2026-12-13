<?php

declare(strict_types=1);

namespace App\Contracts\Runtime;

use App\Data\Runtime\ActionPreview;
use App\Data\Runtime\ActionVerdict;
use App\Enums\Integrations\ActionEffect;
use App\Models\Runtime\Session;

/** A host that looks at each call that changes something before its approval threshold does: it can let it run, insist on asking, or refuse it. */
interface ScreensActions
{
    /**
     * Screen a call; null leaves it to the approval threshold.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function screen(Session $session, string $tool, array $arguments, ActionEffect $effect, ActionPreview $preview): ?ActionVerdict;
}
