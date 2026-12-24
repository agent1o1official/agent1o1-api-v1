<?php

declare(strict_types=1);

namespace App\Services\Agents;

use App\Actions\Approvals\ResolveApproval;
use App\Ai\Tools\Agents\AskUserTool;
use App\Data\Channels\Button;
use App\Data\Channels\InboundMessage;
use App\Data\Channels\OutgoingMessage;
use App\Enums\Agents\ConversationSource;
use App\Enums\Approvals\ApprovalSource;
use App\Enums\Channels\ChannelKind;
use App\Enums\Notifications\NotificationType;
use App\Exceptions\Approvals\ApprovalClosed;
use App\Models\Agents\AgentConversation;
use App\Models\Approvals\Approval;
use App\Models\Auth\User;
use App\Models\Channels\ChannelConversation;
use App\Models\Channels\ChannelMessage;
use App\Models\Runtime\Session;
use App\Models\Runtime\ToolCall;
use App\Services\Approvals\ApprovalForm;
use App\Services\Channels\ChannelManager;
use App\Services\Channels\ChannelOutbox;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Notifications\NotificationLinks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Approve or reject an agent's held action from the Slack, Teams, Discord or Telegram conversation it came from, and ask its questions in any conversation.
 *
 * Only accounts that allow chat approvals get the card, and only a member
 * who may decide the approval can press its buttons; for anyone else a press
 * changes nothing and they are told so. Every other conversation is told an
 * approval is waiting, with a link to decide it in the app.
 */
final readonly class ChatApprovals
{
    public const string SETTING = 'allow_chat_approvals';

    /** The services whose button presses say for sure who pressed them. */
    public const array KINDS = [ChannelKind::Slack, ChannelKind::Teams, ChannelKind::Discord, ChannelKind::Telegram];

    private const int CONTENT_CHARS = 600;

    /**
     * Create a new service instance.
     */
    public function __construct(private ChannelOutbox $outbox, private PlaceCommands $places, private ResolveApproval $resolve, private ChannelManager $channels) {}

    /**
     * Get the button id for a decision on an approval.
     */
    public static function buttonId(bool $approve, string $approvalId): string
    {
        return 'agent:'.($approve ? 'approve' : 'reject').":{$approvalId}";
    }

    /**
     * Post a card with Approve and Reject buttons in the conversation an agent's held action came from.
     */
    public function post(Approval $approval): void
    {
        $channel = $approval->source === ApprovalSource::AgentAction ? $this->channelFor($approval) : null;

        if (! $channel instanceof ChannelConversation) {
            return;
        }

        $call = ToolCall::query()->find($approval->subject_id);

        if ($call instanceof ToolCall && $call->tool === AskUserTool::NAME) {
            $this->postQuestion($approval, $channel, $call);

            return;
        }

        $lines = array_filter([
            "Approval needed: {$approval->title}",
            $approval->summary,
            blank($approval->content_preview) ? null : "\n".Str::limit((string) $approval->content_preview, self::CONTENT_CHARS),
        ]);

        if (! in_array($channel->account->kind, self::KINDS, true) || ($channel->account->settings[self::SETTING] ?? false) !== true) {
            // Nobody here may decide it, so this may be a customer: what would be sent stays in the app.
            $lines = array_filter(["Approval needed: {$approval->title}", $approval->summary]);
            $link = NotificationLinks::absolute(NotificationType::AgentActionApprovalRequested->actionPath($approval->workspace_id, []));
            $this->outbox->send($channel, new OutgoingMessage(implode("\n", [...$lines, '', "Approve or decline in the app: {$link}"])), "agent-approval:{$approval->id}");

            return;
        }

        $this->outbox->send($channel, new OutgoingMessage(implode("\n", $lines), [
            new Button(self::buttonId(true, $approval->id), 'Approve'),
            new Button(self::buttonId(false, $approval->id), 'Reject'),
        ]), "agent-approval:{$approval->id}");
    }

    /**
     * Decide an approval when the message is a press of its button; get whether it was.
     */
    public function handle(ChannelConversation $conversation, ChannelMessage $message, InboundMessage $inbound): bool
    {
        if ($this->answer($conversation, $message, $inbound)) {
            return true;
        }

        if ($inbound->buttonId === null || preg_match('/^agent:(approve|reject):([0-9a-f-]{36})$/i', $inbound->buttonId, $match) !== 1) {
            return false;
        }

        $approval = Approval::query()->where('workspace_id', $conversation->workspace_id)->where('source', ApprovalSource::AgentAction)->find($match[2]);
        $member = $this->places->member($conversation, $inbound);

        $reply = match (true) {
            ! $approval instanceof Approval => 'That approval is no longer there.',
            ($conversation->account->settings[self::SETTING] ?? false) !== true => 'Approvals can\'t be decided from this chat. Open the app to decide.',
            ! $member instanceof User || ! $approval->canBeDecidedBy($member) => 'That approval isn\'t yours to decide.',
            default => $this->decide($approval, $member, mb_strtolower($match[1]) === 'approve', $conversation),
        };

        $this->outbox->send($conversation, new OutgoingMessage($reply), "agent-approval-decided:{$message->id}");

        return true;
    }

    /**
     * Ask the agent's question in the conversation, with its choices as buttons and numbered, so a press or a typed reply answers it.
     */
    private function postQuestion(Approval $approval, ChannelConversation $channel, ToolCall $call): void
    {
        $options = $this->options($call);
        $maxButtons = $this->channels->for($channel->account->kind)->capabilities()->maxButtons;
        $buttons = count($options) <= $maxButtons ? array_map(fn (string $option, int $index): Button => new Button("agent:answer:{$approval->id}:{$index}", Str::limit($option, 60)), $options, array_keys($options)) : [];
        $list = $options === [] ? [] : ['', ...array_map(fn (string $option, int $index): string => ($index + 1).". {$option}", $options, array_keys($options))];

        $this->outbox->send($channel, new OutgoingMessage(implode("\n", [$approval->title, ...$list, '', $options === [] ? 'Reply here with your answer.' : 'Pick one, or reply here with your answer.']), $buttons), "agent-question:{$approval->id}");
    }

    /**
     * Answer the agent's waiting question from a press of one of its choices, or from what was typed; get whether it was an answer.
     */
    private function answer(ChannelConversation $conversation, ChannelMessage $message, InboundMessage $inbound): bool
    {
        $pressed = $inbound->buttonId !== null && preg_match('/^agent:answer:([0-9a-f-]{36}):(\d+)$/i', $inbound->buttonId, $match) === 1;

        if ($inbound->buttonId !== null && ! $pressed) {
            return false;
        }

        $approval = $this->waitingQuestion($conversation, $pressed ? $match[1] : null);
        $call = $approval instanceof Approval ? ToolCall::query()->find($approval->subject_id) : null;

        if (! $approval instanceof Approval || ! $call instanceof ToolCall || (! $pressed && trim($inbound->text) === '')) {
            return $pressed;
        }

        $options = $this->options($call);
        $typed = trim($inbound->text);
        $picked = $pressed ? ($options[(int) $match[2]] ?? null) : (ctype_digit($typed) ? ($options[(int) $typed - 1] ?? null) : null);
        $answer = $picked ?? $typed;
        $multiple = ($call->arguments['multiple'] ?? false) === true;
        $key = $picked === null && $options !== [] && ($call->arguments['allow_other'] ?? false) === true ? 'other' : $this->answerKey($approval);

        try {
            $this->resolve->handle($approval, true, null, inputs: [$key => $multiple && $key === 'answer' ? [$answer] : $answer], channel: $conversation->account->kind->value);
        } catch (ApprovalClosed) {
            $this->outbox->send($conversation, new OutgoingMessage('That question was already answered.'), "agent-answer:{$message->id}");
        }

        return true;
    }

    /**
     * Find the agent's question still waiting in the conversation, or the one a button names.
     */
    private function waitingQuestion(ChannelConversation $conversation, ?string $approvalId): ?Approval
    {
        $sessions = AgentConversation::query()->where('channel_conversation_id', $conversation->id)->whereNotNull('runtime_session_id')->select('runtime_session_id');
        $calls = ToolCall::query()->whereIn('session_id', $sessions)->where('tool', AskUserTool::NAME)->select('id');

        return Approval::query()->pending()->where('workspace_id', $conversation->workspace_id)->where('source', ApprovalSource::AgentAction)->whereIn('subject_id', $calls)
            ->when($approvalId !== null, fn (Builder $query): Builder => $query->whereKey($approvalId))
            ->latest('requested_at')->first();
    }

    /**
     * Get the choices a question offers.
     *
     * @return list<string>
     */
    private function options(ToolCall $call): array
    {
        $arguments = $call->arguments ?? [];

        return ($arguments['fields'] ?? []) !== [] ? [] : array_values(array_unique(array_filter(Cast::strings(is_array($arguments['options'] ?? null) ? $arguments['options'] : []))));
    }

    /** Get the form field a typed answer fills: the single answer, else the first field. */
    private function answerKey(Approval $approval): string
    {
        $keys = array_column(ApprovalForm::fields($approval->form ?? []), 'key');

        return in_array('answer', $keys, true) || $keys === [] ? 'answer' : Cast::string($keys[0]);
    }

    /**
     * Record the decision, getting the line to post.
     */
    private function decide(Approval $approval, User $member, bool $approve, ChannelConversation $conversation): string
    {
        try {
            $this->resolve->handle($approval, $approve, $member, channel: $conversation->account->kind->value);
        } catch (ApprovalClosed) {
            return "That was already decided: {$approval->title}";
        }

        return ($approve ? 'Approved' : 'Rejected')." by {$member->name}: {$approval->title}";
    }

    /**
     * Get the channel conversation an agent's held action came from.
     */
    private function channelFor(Approval $approval): ?ChannelConversation
    {
        $call = ToolCall::query()->find($approval->subject_id);
        $session = $call instanceof ToolCall ? Session::query()->where('host', AgentHost::KEY)->find($call->session_id) : null;
        $conversation = $session instanceof Session ? AgentConversation::query()->with('channelConversation.account')->where('source', ConversationSource::Channel)->find($session->host_id) : null;

        return $conversation?->channelConversation;
    }
}
