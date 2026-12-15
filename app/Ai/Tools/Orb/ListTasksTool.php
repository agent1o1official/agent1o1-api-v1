<?php

declare(strict_types=1);

namespace App\Ai\Tools\Orb;

use App\Enums\Orb\TaskStatus;
use App\Models\Orb\Task;
use App\Models\Runtime\Session;
use App\Services\Orb\Tasks\TaskSummary;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** List the member's tasks on one list: active, suggested, saved for later, or history. */
final readonly class ListTasksTool implements Tool
{
    public const string NAME = 'list_tasks';

    private const int LIMIT = 50;

    public function __construct(private Session $session) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Lists the person\'s tasks with their ids, status, steps and schedules. The active list is the default; ask for suggested, saved or history (done and stopped) when needed.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $summary = resolve(TaskSummary::class);
        $lines = Task::query()
            ->where('workspace_id', $this->session->workspace_id)
            ->where('user_id', $this->session->user_id)
            ->whereIn('status', TaskStatus::forList($request->string('list', 'active')->toString()))
            ->with(['steps', 'trigger'])
            ->orderByDesc('needs_input')
            ->latest('updated_at')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (Task $task): string => $summary->line($task));

        return $lines->isEmpty() ? 'No tasks on that list.' : $lines->implode("\n");
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'list' => $schema->string()->enum(['active', 'suggested', 'saved', 'history']),
        ];
    }
}
