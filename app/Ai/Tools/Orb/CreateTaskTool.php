<?php

declare(strict_types=1);

namespace App\Ai\Tools\Orb;

use App\Actions\Orb\CreateTask;
use App\Data\Orb\NewTask;
use App\Enums\Orb\TaskOrigin;
use App\Enums\Orb\TaskPreset;
use App\Exceptions\ApiException;
use App\Models\Auth\User;
use App\Models\Runtime\Session;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Orb\Tasks\TaskSummary;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Add a task to the member's list, with steps and a schedule when it repeats. */
final readonly class CreateTaskTool implements Tool
{
    public const string NAME = 'create_task';

    public function __construct(private Session $session) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Adds a task to the person\'s task list, with its own page and chat. Use it for work that takes more than one reply, that they want tracked, or that repeats: a morning brief, check-ins, a follow-up at a set time, or a routine. A preset fills in a sensible title, instructions and schedule. Schedules are cron expressions in the workspace time zone, or run_once_at for a single time.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $session = $this->session->loadMissing(['user', 'workspace']);

        if (! $session->user instanceof User) {
            return 'This chat has no member to add a task for.';
        }

        $preset = TaskPreset::tryFrom($request->string('preset')->toString());
        $schedule = array_filter(['cron' => $request->string('schedule_cron')->toString(), 'run_once_at' => $request->string('run_once_at')->toString(), 'timezone' => $request->string('timezone')->toString()], filled(...));

        try {
            $task = resolve(CreateTask::class)->handle(new NewTask(
                user: $session->user,
                workspace: $session->workspace,
                title: $request->filled('title') ? $request->string('title')->toString() : null,
                instructions: $request->filled('instructions') ? $request->string('instructions')->toString() : null,
                steps: Cast::strings($request->array('steps')),
                preset: $preset,
                schedule: $schedule === [] ? null : $schedule,
                quiet: $request->has('quiet') ? $request->boolean('quiet') : null,
                origin: $request->boolean('suggested') ? TaskOrigin::Suggestion : null,
            ));
        } catch (ApiException $e) {
            return "Couldn't add the task: {$e->getMessage()}";
        }

        return 'Task added: '.resolve(TaskSummary::class)->line($task);
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string(),
            'instructions' => $schema->string()->description('What to do each time the task runs, in the person\'s words.'),
            'steps' => $schema->array()->items($schema->string()),
            'preset' => $schema->string()->enum(array_column(TaskPreset::cases(), 'value')),
            'schedule_cron' => $schema->string()->description('e.g. "0 8 * * 1-5" for 8am on weekdays.'),
            'run_once_at' => $schema->string()->description('ISO date and time for a one-off run, such as a follow-up.'),
            'timezone' => $schema->string(),
            'quiet' => $schema->boolean()->description('Only report when something needs the person.'),
            'suggested' => $schema->boolean()->description('True when you are suggesting it rather than they asked.'),
        ];
    }
}
