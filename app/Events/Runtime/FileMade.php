<?php

declare(strict_types=1);

namespace App\Events\Runtime;

use App\Models\Artifacts\Artifact;
use App\Models\Runtime\Session;
use Illuminate\Foundation\Events\Dispatchable;

/** A session made or exported a file; its host hears it to keep the file in its own place. */
final readonly class FileMade
{
    use Dispatchable;

    public function __construct(public Session $session, public Artifact $artifact) {}
}
