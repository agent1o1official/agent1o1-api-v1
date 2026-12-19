<?php

declare(strict_types=1);

namespace App\Exceptions\Triggers;

use RuntimeException;

/** Thrown when a provider refuses a watch in words, which a retry won't change. */
final class WatchRefused extends RuntimeException {}
