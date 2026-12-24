<?php

declare(strict_types=1);

namespace App\Exceptions\Channels;

use RuntimeException;

/** Thrown when a push service says a device's token no longer works, so it is forgotten. */
final class PushTokenInvalid extends RuntimeException {}
