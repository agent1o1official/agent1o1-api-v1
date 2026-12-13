<?php

declare(strict_types=1);

namespace App\Contracts\Integrations;

/** A flow step the workflow engine carries out itself, such as a wait or a loop; it only means something inside a run. */
interface HandledByEngine {}
