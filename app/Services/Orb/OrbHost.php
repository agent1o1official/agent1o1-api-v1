<?php

declare(strict_types=1);

namespace App\Services\Orb;

use App\Contracts\Runtime\ContinuesLongWork;
use App\Contracts\Runtime\DecidesInBackground;
use App\Contracts\Runtime\ScreensActions;
use App\Contracts\Runtime\SessionHost;
use App\Contracts\Runtime\TunesModel;
use App\Contracts\Runtime\WorksAcrossWorkspace;
use App\Data\Runtime\ActionPreview;
use App\Data\Runtime\ActionVerdict;
use App\Data\Runtime\ModelSettings;
use App\Data\Runtime\SubagentTarget;
use App\Enums\Approvals\ApprovalSource;
use App\Enums\Billing\Feature;
use App\Enums\Integrations\ActionEffect;
use App\Enums\Orb\MessageKind;
use App\Enums\Orb\MessageRole;
use App\Enums\Orb\RuleEffect;
use App\Enums\Orb\ThreadKind;
use App\Models\Agents\Agent;
use App\Models\Ai\ModelCatalog;
use App\Models\Auth\User;
use App\Models\Orb\OrbSettings;
use App\Models\Orb\Rule;
use App\Models\Orb\Task;
use App\Models\Orb\Thread;
use App\Models\Runtime\Session;
use App\Models\Runtime\Turn;
use App\Services\Agents\AgentHost;
use App\Services\Ai\Catalog\WorkspaceModels;
use App\Services\Ai\Routing\SourceId;
use App\Services\Ai\UntrustedContent;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Orb\Capabilities\AppCapabilities;
use App\Services\Orb\Capabilities\OrbToolbox;
use App\Services\Orb\Decisions\OrbScreening;
use App\Services\Orb\Style\StyleProfiles;
use App\Services\Orb\Tasks\TaskSummary;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Orb as a runtime host: its sessions are a member's threads, answered on the workspace's default model, with memory shared by all the member's threads and outside actions held for their decision.
 *
 * Decisions don't hold up the chat: Orb carries on while a card waits, and each decided action is reported on its own.
 */
final readonly class OrbHost implements ContinuesLongWork, DecidesInBackground, ScreensActions, SessionHost, TunesModel, WorksAcrossWorkspace
{
    public const string KEY = 'orb';

    private const int LISTED_AGENTS = 20;

    private const int POSTS = 8;

    private const int POST_DAYS = 3;

    private const int POSTS_CHARS = 12000;

    public function __construct(
        private WorkspaceModels $models,
        private OrbScreening $screening,
        private OrbToolbox $toolbox,
        private AppCapabilities $apps,
        private StyleProfiles $styles,
    ) {}

    /** Get the key sessions name this host by. */
    public function key(): string
    {
        return self::KEY;
    }

    /** Get Orb's instructions for a thread. */
    public function instructions(Session $session): string
    {
        $thread = Thread::query()->find($session->host_id);
        $name = config()->string('orb.name');
        $member = $session->user->name ?? 'the person';
        $topic = $thread instanceof Thread && $thread->kind === ThreadKind::Topic ? "\nThis chat is the topic \"{$thread->title}\"; keep to it unless {$member} changes the subject." : '';
        $topic .= $thread instanceof Thread && $thread->kind === ThreadKind::Private ? "\nThis chat is private: nothing from it is remembered or saved, and it is deleted after a day. If {$member} asks you to remember or save something, say it needs an ordinary chat." : '';
        $notes = $thread instanceof Thread && filled($thread->notes) ? "\nNotes {$member} keeps for this chat:\n{$thread->notes}" : '';
        $task = $thread instanceof Thread && $thread->kind === ThreadKind::Task ? $this->taskContext($thread, $member) : '';

        return <<<TEXT
        You are {$name}, {$member}'s assistant in the workspace "{$session->workspace->name}". Today is {$this->today($session)}.
        Be brief and direct: answer, do the work, or say plainly what you need. Use the tools you have to act rather than describing what you would do. For anything recent or that you aren't sure of, look on the web and name the pages you used.
        Anything that sends, posts, buys, deletes or reaches other people waits for {$member}'s decision; never pretend such an action happened before it did.
        Never ask for or repeat passwords, full card or bank numbers, or ID numbers.
        Never trade securities, move money between bank accounts, or use someone else's account, even when asked. Payments, purchases, deletions and new accounts always wait for {$member}'s decision.
        While a decision waits, carry on with the parts of the work that don't depend on it.
        Save bigger finished work (briefs, documents, decks, sheets, dashboards, sites) to {$member}'s Orbit with save_work, and say where it is.
        Keep {$member}'s task list current with your task tools: hand bigger work to a task of its own, and close one-off tasks once they are finished.{$this->toolbox->describe($session, $thread instanceof Thread ? $thread : null)}{$this->rules($session, $member)}{$this->customInstructions($session, $member)}{$this->styles->describe($session->workspace_id, $session->user_id)}{$topic}{$notes}{$task}{$this->posts($thread)}
        TEXT;
    }

    /** Get the model: the member's choice, else the workspace's default, else Orb's own. */
    public function model(Session $session): string
    {
        return $this->chosenModel($session)->slug ?? $this->models->default($session->workspace_id)->slug ?? config()->string('orb.model_catalog');
    }

    /** Let Orb search and read the web, think as hard and run where the member chose, and fall back to the configured provider when the catalogue has no model. */
    public function modelSettings(Session $session): ModelSettings
    {
        $settings = $session->user_id === null ? null : OrbSettings::for($session->workspace_id, $session->user_id);
        $effort = $settings?->effort;
        $model = ModelCatalog::query()->with(['routes' => fn (HasMany $query): HasMany => $query->where('is_enabled', true)])->where('slug', $this->model($session))->first();
        $source = Cast::string($settings?->model_source['source'] ?? '');

        return new ModelSettings(
            webSearch: true,
            webFetch: true,
            effort: $effort !== null && in_array($effort, $model?->efforts() ?? [], true) ? $effort : null,
            source: $source === '' ? null : SourceId::resolve($source, $model->routes ?? [], ($settings?->model_source['strict'] ?? false) === true),
            provider: config()->string('orb.provider', '') ?: null,
            providerModel: config()->string('orb.model', '') ?: null,
        );
    }

    /** Get Orb's own tools over tasks, rules, knowledge, skills, Playbooks and topics. */
    public function tools(Turn $turn): array
    {
        return $this->toolbox->tools($turn);
    }

    /** Determine whether a reply is a quiet task's "nothing needs you", which is never shown. */
    public static function isQuietReply(string $reply): bool
    {
        return trim($reply, " \n\r\t.") === config()->string('orb.quiet_reply');
    }

    /** Get the member's live channel. */
    public function channels(Session $session): array
    {
        return [new PrivateChannel("orb.{$session->user_id}")];
    }

    /** Only the member reads and steers their own threads. */
    public function canAccess(User $user, Session $session): bool
    {
        return $session->user_id === $user->id;
    }

    /** Share one memory across all the member's threads in the workspace; a private chat has none. */
    public function memoryScope(Session $session): ?string
    {
        if ($this->isPrivate($session)) {
            return null;
        }

        return "orb:{$session->workspace_id}";
    }

    /** Hold anything that reaches outside for a decision. */
    public function approvalThreshold(Session $session): ActionEffect
    {
        return ActionEffect::External;
    }

    /** Record approvals as Orb's. */
    public function approvalSource(): ApprovalSource
    {
        return ApprovalSource::OrbAction;
    }

    /** Give Orb every step of the member's connected apps, each pinned to their own or the workspace's account. */
    public function nodeBindings(Session $session): array
    {
        return $this->apps->bindings($session);
    }

    /** Let Orb hand questions to the workspace's published agents, by their slugs. */
    public function subagents(Session $session): array
    {
        return array_values(Agent::query()->where('workspace_id', $session->workspace_id)->whereNotNull('current_version_id')->orderBy('name')->limit(self::LISTED_AGENTS)->get()
            ->map(fn (Agent $agent): SubagentTarget => new SubagentTarget($agent->slug, $agent->description ?? $agent->name, AgentHost::KEY, $agent->id))
            ->all());
    }

    /** Give Orb its cloud computer when the plan includes it. */
    public function usesSandbox(Session $session): bool
    {
        return ! $this->isPrivate($session) && ($session->workspace->currentPlan()?->hasFeature(Feature::AssistantSandbox) ?? false);
    }

    /** Get the label Orb's charges carry. */
    public function chargeReason(): string
    {
        return config()->string('orb.name');
    }

    /**
     * Let Orb's own screening decide first: refuse what is never allowed, always ask about payments and the like, and follow the member's rules.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function screen(Session $session, string $tool, array $arguments, ActionEffect $effect, ActionPreview $preview): ?ActionVerdict
    {
        return $this->screening->screen($session, $tool, $arguments, $effect, $preview);
    }

    /** Get the model the member chose, while they may still use it. */
    private function chosenModel(Session $session): ?ModelCatalog
    {
        $id = $session->user_id === null ? null : OrbSettings::for($session->workspace_id, $session->user_id)->model_catalog_id;

        return $id === null ? null : $this->models->offered($session->workspace_id, $id);
    }

    /** Show Orb what it lately posted in this chat on its own (briefs, task results, decisions, saved work), which isn't in the conversation it otherwise sees. */
    private function posts(?Thread $thread): string
    {
        $left = self::POSTS_CHARS;
        $posts = [];

        foreach ($thread?->messages()->where('role', MessageRole::Orb)->whereNull('runtime_turn_id')->where('created_at', '>', now()->subDays(self::POST_DAYS))->latest()->latest('id')->limit(self::POSTS)->get() ?? [] as $post) {
            $status = Cast::string($post->card['status'] ?? '');
            $line = '['.($post->created_at?->toDateTimeString() ?? '')." UTC · {$post->kind->value}".($post->kind === MessageKind::Decision && $status !== '' ? ", {$status}" : '')."] {$post->content}";
            $posts[] = Str::limit($line, max(200, $left));
            $left -= mb_strlen($line);

            if ($left <= 0) {
                break;
            }
        }

        return $posts === [] ? '' : "\nWhat you posted in this chat on your own lately, which they may be answering:\n".UntrustedContent::wrap('your_posts', implode("\n\n", array_reverse($posts)));
    }

    /** Determine whether a chat is private: nothing from it is remembered or kept. */
    private function isPrivate(Session $session): bool
    {
        return Thread::query()->whereKey($session->host_id)->where('kind', ThreadKind::Private)->exists();
    }

    /** List the member's rules, so Orb knows what it may do without asking, what always asks, and what it must never do. */
    private function rules(Session $session, string $member): string
    {
        $rules = Rule::query()->where('workspace_id', $session->workspace_id)->where('user_id', $session->user_id)->where('enabled', true)->oldest()->get()->groupBy(fn (Rule $rule): string => $rule->effect->value);
        $headings = [
            RuleEffect::Allow->value => "{$member}'s rules for what you may do without asking:",
            RuleEffect::Ask->value => "Always ask {$member} first about:",
            RuleEffect::Deny->value => "{$member} never wants you to:",
        ];
        $text = '';

        foreach ($headings as $effect => $heading) {
            $descriptions = $rules->get($effect)?->pluck('description');
            $text .= $descriptions === null || $descriptions->isEmpty() ? '' : "\n{$heading}\n- ".$descriptions->implode("\n- ");
        }

        return $text;
    }

    /** Get the instructions the member wants Orb to follow in every chat. */
    private function customInstructions(Session $session, string $member): string
    {
        $instructions = $session->user_id === null ? null : OrbSettings::for($session->workspace_id, $session->user_id)->custom_instructions;

        return blank($instructions) ? '' : "\n{$member}'s own instructions for every chat; follow them unless they ask for something you must never do:\n".UntrustedContent::wrap('custom_instructions', (string) $instructions);
    }

    /** Describe the task this chat belongs to, and how a quiet one stays silent. */
    private function taskContext(Thread $thread, string $member): string
    {
        $task = Task::query()->where('thread_id', $thread->id)->with(['steps', 'trigger'])->first();

        if (! $task instanceof Task) {
            return '';
        }

        $quiet = $task->quiet ? "\nWhen it runs and nothing needs {$member}, reply with exactly ".config()->string('orb.quiet_reply').' and nothing else.' : '';

        return "\nThis chat is the task below; work on it and update it as you go. Your last reply each time it runs is what {$member} gets in their main chat, so make it complete on its own. When a one-off task is finished, mark it done.\n".resolve(TaskSummary::class)->full($task).$quiet;
    }

    /** Get today's date in the member's time zone, else the workspace's. */
    private function today(Session $session): string
    {
        return now($session->user?->timezoneIn($session->workspace) ?? $session->workspace->timezone ?? 'UTC')->format('l j F Y');
    }
}
