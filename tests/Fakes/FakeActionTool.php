<?php

declare(strict_types=1);

namespace Tests\Fakes;

use App\Contracts\Runtime\ActsWithEffect;
use App\Data\Runtime\ActionPreview;
use App\Enums\Integrations\ActionEffect;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** An action tool with any name and effect, recording each time it really ran. */
final class FakeActionTool implements ActsWithEffect, Tool
{
    /** @var list<string> */
    public static array $ran = [];

    public function __construct(
        private readonly string $name,
        private readonly ActionEffect $effect = ActionEffect::External,
    ) {}

    public function name(): string
    {
        return $this->name;
    }

    public function description(): string
    {
        return "Do {$this->name}.";
    }

    public function handle(Request $request): string
    {
        self::$ran[] = $this->name;

        return "{$this->name} done";
    }

    public function schema(JsonSchema $schema): array
    {
        return ['to' => $schema->string()];
    }

    public function effect(array $arguments): ActionEffect
    {
        return $this->effect;
    }

    public function preview(array $arguments): ActionPreview
    {
        $to = is_string($arguments['to'] ?? null) ? $arguments['to'] : null;

        return new ActionPreview("Run {$this->name}", destination: $to, recipients: $to === null ? [] : [$to]);
    }
}
