<?php

declare(strict_types=1);

namespace App\Contracts\Triggers;

/** A kind of target whose schedule stays on however many runs it misses, so it picks up by itself once it can run again. */
interface ForgivesMissedRuns {}
