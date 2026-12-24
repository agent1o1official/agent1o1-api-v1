<?php

declare(strict_types=1);

namespace App\Services\Runtime\Context;

use App\Enums\Runtime\MessageRole;
use App\Exceptions\Ai\ModelUnavailable;
use App\Models\Ai\ModelCatalog;
use App\Models\Runtime\Message;
use App\Models\Runtime\Session;
use App\Models\Runtime\Turn;
use App\Services\Ai\UntrustedContent;
use App\Services\Runtime\Hosts\SessionHosts;
use App\Services\Runtime\Memory\MemoryStore;
use App\Services\Runtime\Tools\ToolRegistry;

/**
 * Estimate how full a chat's context window is and with what, so a person can see when the older part is about to be summarized.
 */
final readonly class ContextMeter
{
    /**
     * Create a new service instance.
     */
    public function __construct(
        private SessionHosts $hosts,
        private ToolRegistry $tools,
        private MemoryStore $memories,
        private Compactor $compactor,
    ) {}

    /**
     * Measure the session as its next turn would send it.
     *
     * @return array{window_tokens: int, used_tokens: int, percent: int, summarized_messages: int, parts: array{instructions: int, tools: int, summary: int, conversation: int}}
     */
    public function measure(Session $session): array
    {
        $host = $this->hosts->for($session);
        $scope = $host->memoryScope($session);
        $latest = $session->turns()->latest()->latest('id')->first();
        $window = $this->window($session);

        $instructions = ContextBudget::estimate(implode("\n\n", [
            $host->instructions($session),
            UntrustedContent::RULE,
            $scope !== null && $session->user_id !== null ? (string) $this->memories->forInstructions($session, $scope) : '',
        ]));
        $tools = $latest instanceof Turn ? min(count($this->tools->forTurn($latest, $host)), config()->integer('runtime.context.shelve_tools_above')) : 0;
        $parts = [
            'instructions' => $instructions,
            'tools' => $tools * config()->integer('runtime.context.tokens_per_tool'),
            'summary' => ContextBudget::estimate((string) $this->compactor->latestRecap($session)),
            'conversation' => $this->conversationTokens($session),
        ];
        $used = array_sum($parts);

        return [
            'window_tokens' => $window,
            'used_tokens' => $used,
            'percent' => (int) min(100, round($used / max(1, $window) * 100)),
            'summarized_messages' => $session->messages()->whereNotNull('compacted_into_id')->count(),
            'parts' => $parts,
        ];
    }

    /** Get the window of the model the session answers on. */
    private function window(Session $session): int
    {
        try {
            $model = $this->hosts->for($session)->model($session);
        } catch (ModelUnavailable) {
            $model = null;
        }

        return ($model === null ? null : ModelCatalog::query()->where('slug', $model)->first()?->contextWindow()) ?? config()->integer('runtime.context.default_window_tokens');
    }

    /** Estimate the messages still sent to the model, with what their tools returned. */
    private function conversationTokens(Session $session): int
    {
        return (int) $session->messages()
            ->current()
            ->whereIn('role', [MessageRole::User, MessageRole::Assistant, MessageRole::Decision])
            ->whereNull('compacted_into_id')
            ->latest()
            ->latest('id')
            ->limit(config()->integer('runtime.history_messages'))
            ->get()
            ->sum(fn (Message $message): int => ContextBudget::estimate($message->content.($message->tool_results === null ? '' : json_encode($message->tool_results))));
    }
}
