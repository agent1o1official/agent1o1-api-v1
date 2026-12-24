<?php

declare(strict_types=1);

namespace App\Ai\Tools\Agents;

use App\Contracts\Runtime\ActsWithEffect;
use App\Data\Runtime\ActionPreview;
use App\Enums\Integrations\ActionEffect;
use App\Models\Agents\AgentConversation;
use App\Services\Agents\AgentFollowUps;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Let an agent come back to a conversation later on its own, once or on a schedule. */
final readonly class ScheduleFollowUpTool implements ActsWithEffect, Tool
{
    public const string NAME = 'schedule_follow_up';

    public function __construct(private AgentConversation $conversation) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Schedules yourself to come back to this conversation later and do a task, once (run_at) or repeating (cron). Use it when they ask for a reminder, a later check or regular updates. Write the task so you can do it without asking again.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        return resolve(AgentFollowUps::class)->schedule($this->conversation, $request->string('title')->toString(), $request->string('task')->toString(), $request->string('run_at')->toString(), $request->string('cron')->toString());
    }

    /**
     * It changes something that lasts.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function effect(array $arguments): ActionEffect
    {
        return ActionEffect::Write;
    }

    /**
     * Show what would change.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function preview(array $arguments): ActionPreview
    {
        return new ActionPreview(title: 'Schedule a follow-up: '.Cast::string($arguments['title'] ?? ''), summary: Cast::string($arguments['run_at'] ?? '') ?: 'Repeats: '.Cast::string($arguments['cron'] ?? ''), contentPreview: Cast::string($arguments['task'] ?? ''));
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->required(),
            'task' => $schema->string()->required()->description('What to do when the time comes.'),
            'run_at' => $schema->string()->description('For once: the date and time on their clock, such as 2026-05-04 09:00.'),
            'cron' => $schema->string()->description('For repeating: a five-part cron expression on their clock.'),
        ];
    }
}
