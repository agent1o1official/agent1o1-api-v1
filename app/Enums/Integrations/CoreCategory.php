<?php

declare(strict_types=1);

namespace App\Enums\Integrations;

/** The built-in node categories; each app has its own category too, named by its key. */
enum CoreCategory: string
{
    case TriggersEvents = 'triggers-events';
    case InputsOutputs = 'inputs-outputs';
    case AiAutomation = 'ai-automation';
    case FlowLogic = 'flow-logic';
    case DataTransform = 'data-transform';
    case Custom = 'custom';

    /** Get the label people see. */
    public function label(): string
    {
        return match ($this) {
            self::TriggersEvents => 'Triggers & Events',
            self::InputsOutputs => 'Inputs & Outputs',
            self::AiAutomation => 'AI / Automation',
            self::FlowLogic => 'Flow Logic',
            self::DataTransform => 'Data Transform',
            self::Custom => 'Your Custom Nodes',
        };
    }
}
