<?php

declare(strict_types=1);

namespace App\Exceptions\Runtime;

use RuntimeException;

/** Thrown when a session's computer stopped, so a fresh one is needed. */
final class SandboxGone extends RuntimeException {}
