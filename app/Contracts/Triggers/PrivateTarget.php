<?php

declare(strict_types=1);

namespace App\Contracts\Triggers;

/** A kind of target that belongs to one member, so its triggers are managed on its own page and never through the workspace's triggers. */
interface PrivateTarget {}
