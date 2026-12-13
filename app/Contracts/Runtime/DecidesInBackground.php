<?php

declare(strict_types=1);

namespace App\Contracts\Runtime;

/**
 * A host whose decisions don't hold up the conversation: a turn finishes while its calls wait, and each call is run and reported in a turn of its own once decided.
 */
interface DecidesInBackground {}
