<?php

declare(strict_types=1);

namespace App\Enums\Workflows;

/** The steps that start a workflow. */
enum TriggerNodeType: string
{
    case Manual = 'manual_trigger';
    case Schedule = 'schedule_trigger';
    case Webhook = 'webhook_trigger';
    case Polling = 'polling_trigger';

    /** Determine whether a step type is one of them. */
    public static function isTriggerNode(string $type): bool
    {
        return self::tryFrom($type) !== null;
    }
}
