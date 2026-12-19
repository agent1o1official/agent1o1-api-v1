<?php

declare(strict_types=1);

namespace App\Listeners\Agents;

use App\Events\Runtime\FileMade;
use App\Jobs\Agents\IndexAgentFileJob;
use App\Services\Agents\AgentHost;

/** Make a text file an agent made searchable by that agent later. */
final readonly class IndexAgentFile
{
    /** Handle the event. */
    public function handle(FileMade $event): void
    {
        if ($event->session->host === AgentHost::KEY && in_array($event->artifact->mime_type, IndexAgentFileJob::TEXT_TYPES, true)) {
            dispatch(new IndexAgentFileJob($event->artifact->id));
        }
    }
}
