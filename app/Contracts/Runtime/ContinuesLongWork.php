<?php

declare(strict_types=1);

namespace App\Contracts\Runtime;

/** A host whose turns carry on past one worker's time: the turn stops between steps and picks up where it was, instead of failing. */
interface ContinuesLongWork {}
