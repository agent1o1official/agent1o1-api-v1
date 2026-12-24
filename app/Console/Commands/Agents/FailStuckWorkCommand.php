<?php

declare(strict_types=1);

namespace App\Console\Commands\Agents;

use App\Actions\Agents\FailStuckAgentWork;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Fail eval cases and reflection reviews that stopped without finishing. */
#[Signature('agents:fail-stuck-work')]
#[Description('Fail agent eval cases and reviews that stopped without finishing')]
final class FailStuckWorkCommand extends Command
{
    /** Execute the console command. */
    public function handle(FailStuckAgentWork $failStuck): int
    {
        $failed = $failStuck->handle();

        $this->components->info("{$failed['eval_cases']} stuck eval cases and {$failed['reviews']} stuck reviews failed.");

        return self::SUCCESS;
    }
}
