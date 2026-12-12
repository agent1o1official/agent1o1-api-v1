<?php

declare(strict_types=1);

namespace App\Exceptions\Skills;

use RuntimeException;

/** Thrown when edits can't be published to a skill repository; local edits are kept. */
final class SkillPublishBlocked extends RuntimeException {}
