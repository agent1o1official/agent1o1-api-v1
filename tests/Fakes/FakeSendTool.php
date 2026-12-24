<?php

declare(strict_types=1);

namespace Tests\Fakes;

use App\Contracts\Runtime\ActsWithEffect;
use App\Data\Runtime\ActionPreview;
use App\Enums\Integrations\ActionEffect;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** A tool that sends something outside, counting how often it really ran. */
final class FakeSendTool implements ActsWithEffect, Tool
{
    public static int $sent = 0;

    public function name(): string
    {
        return 'send_note';
    }

    public function description(): string
    {
        return 'Send a note to someone.';
    }

    public function handle(Request $request): string
    {
        self::$sent++;

        return 'sent to '.$request->string('to');
    }

    public function schema(JsonSchema $schema): array
    {
        return ['to' => $schema->string()->required()];
    }

    public function effect(array $arguments): ActionEffect
    {
        return ActionEffect::External;
    }

    public function preview(array $arguments): ActionPreview
    {
        return new ActionPreview('Send a note', destination: is_string($arguments['to'] ?? null) ? $arguments['to'] : null);
    }
}
