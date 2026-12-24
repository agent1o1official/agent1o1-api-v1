<?php

declare(strict_types=1);

namespace App\Services\Orb\Capabilities;

use App\Ai\Tools\Orb\AddRuleTool;
use App\Ai\Tools\Orb\CreateTaskTool;
use App\Ai\Tools\Orb\ListPlaybooksTool;
use App\Ai\Tools\Orb\ListTasksTool;
use App\Ai\Tools\Orb\PostToTopicTool;
use App\Ai\Tools\Orb\ReadTopicTool;
use App\Ai\Tools\Orb\ReplyToCustomerTool;
use App\Ai\Tools\Orb\RunPlaybookTool;
use App\Ai\Tools\Orb\SaveToKnowledgeTool;
use App\Ai\Tools\Orb\SaveWorkTool;
use App\Ai\Tools\Orb\SearchChatsTool;
use App\Ai\Tools\Orb\StopWatchingTool;
use App\Ai\Tools\Orb\UpdateStyleTool;
use App\Ai\Tools\Orb\UpdateTaskTool;
use App\Ai\Tools\Orb\WatchForReplyTool;
use App\Ai\Tools\Runtime\CheckPlaybookRunTool;
use App\Ai\Tools\Runtime\CreateFileTool;
use App\Ai\Tools\Runtime\ImportSkillsTool;
use App\Ai\Tools\Runtime\ReadKnowledgeTool;
use App\Ai\Tools\Runtime\SearchKnowledgeTool;
use App\Ai\Tools\Runtime\UseSkillTool;
use App\Enums\Orb\TaskOrigin;
use App\Enums\Orb\ThreadKind;
use App\Enums\Workspaces\Permission;
use App\Models\Auth\User;
use App\Models\Orb\OrbSettings;
use App\Models\Orb\Task;
use App\Models\Orb\Thread;
use App\Models\Runtime\Session;
use App\Models\Runtime\Turn;
use App\Models\Skills\Skill;
use Laravel\Ai\Contracts\Tool;

/**
 * Orb's own tools over the areas it works across: tasks and rules, knowledge, Orbit, skills, Playbooks and the member's topics. App actions come as node bindings.
 */
final readonly class OrbToolbox
{
    private const int LISTED_SKILLS = 30;

    private const int LISTED_TOPICS = 20;

    public function __construct(private AppCapabilities $apps) {}

    /**
     * Get the tools for a turn.
     *
     * @return list<Tool>
     */
    public function tools(Turn $turn): array
    {
        $session = $turn->session;
        $task = $session->host_id === null ? null : Task::query()->where('workspace_id', $session->workspace_id)->where('thread_id', $session->host_id)->first();
        if (Thread::query()->whereKey($session->host_id)->where('kind', ThreadKind::Private)->exists()) {
            return [new SearchKnowledgeTool($session), new ReadKnowledgeTool($session), new UseSkillTool($session)];
        }

        $taskId = $task?->id;
        $handoff = $task instanceof Task && $task->origin === TaskOrigin::Handoff ? [new ReplyToCustomerTool($task)] : [];
        $search = $session->user_id !== null && OrbSettings::for($session->workspace_id, $session->user_id)->chat_search_enabled ? [new SearchChatsTool($session)] : [];

        $member = $session->user;
        $imports = $member instanceof User && $session->workspace->allows($member, Permission::AgentSkillManage) ? [new ImportSkillsTool($session->workspace, $member)] : [];

        return [
            ...$handoff,
            ...$imports,
            ...$search,
            new CreateTaskTool($session, starts: ! $task instanceof Task),
            new UpdateTaskTool($session, is_string($taskId) ? $taskId : null),
            new ListTasksTool($session),
            new AddRuleTool($session),
            new SearchKnowledgeTool($session),
            new ReadKnowledgeTool($session),
            new SaveToKnowledgeTool($session),
            new SaveWorkTool($session),
            new CreateFileTool($session, $turn),
            new WatchForReplyTool($session),
            new StopWatchingTool($session),
            new UseSkillTool($session),
            new ListPlaybooksTool($session),
            new RunPlaybookTool($session),
            new CheckPlaybookRunTool($session),
            new ReadTopicTool($session),
            new PostToTopicTool($session),
            new UpdateStyleTool($session),
        ];
    }

    /** Describe what Orb can reach for a thread: the member's apps, their skills, and from the main thread their topics. */
    public function describe(Session $session, ?Thread $thread): string
    {
        $apps = $this->apps->appNames($session);
        $skills = UseSkillTool::visible($session)->orderBy('name')->limit(self::LISTED_SKILLS)->get(['slug', 'name', 'description'])
            ->map(fn (Skill $skill): string => "- {$skill->slug}: {$skill->name}".($skill->description === null ? '' : " ({$skill->description})"));
        $topics = $thread?->kind === ThreadKind::Main
            ? Thread::query()->where('workspace_id', $session->workspace_id)->where('user_id', $session->user_id)->where('kind', ThreadKind::Topic)->whereNull('archived_at')->latest('last_message_at')->limit(self::LISTED_TOPICS)->get(['id', 'title'])
                ->map(fn (Thread $topic): string => "- [{$topic->id}] {$topic->title}")
            : collect();

        return ($apps === [] ? "\nNo apps are connected yet; when a request needs one, suggest connecting it in Apps." : "\nYou can act in these connected apps: ".implode(', ', $apps).'.')
            .($skills->isEmpty() ? '' : "\nSkills you can load with use_skill:\n".$skills->implode("\n"))
            .($topics->isEmpty() ? '' : "\nTheir topics, which you can read and post in:\n".$topics->implode("\n"));
    }
}
