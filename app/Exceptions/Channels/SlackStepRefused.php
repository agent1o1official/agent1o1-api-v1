<?php

declare(strict_types=1);

namespace App\Exceptions\Channels;

use RuntimeException;

/** Thrown when a Slack step can't start; its message goes back to Slack as the step's error. */
final class SlackStepRefused extends RuntimeException {}
