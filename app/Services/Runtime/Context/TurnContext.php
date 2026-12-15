<?php

declare(strict_types=1);

namespace App\Services\Runtime\Context;

use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Contracts\Runtime\SessionHost;
use App\Contracts\Runtime\TunesModel;
use App\Data\Runtime\ModelSettings;
use App\Models\Ai\ModelCatalog;
use App\Models\Runtime\Turn;
use App\Services\Ai\UntrustedContent;
use App\Services\Runtime\Memory\MemoryStore;
use App\Services\Runtime\Safety\ToolGate;
use App\Services\Runtime\Tools\ToolRegistry;
use Throwable;

/**
 * Assemble what a turn sends the model: instructions with what is remembered and the summary of earlier talk, the turn's tools, and history fitted to the window.
 *
 * A long session is summarized first; a failed summary leaves it whole.
 */
final readonly class TurnContext
{
    public function __construct(
        private ToolRegistry $tools,
        private Transcript $transcript,
        private Compactor $compactor,
        private MemoryStore $memories,
        private ToolGate $gate,
    ) {}

    /** Build the agent for a turn on a model. */
    public function agentFor(Turn $turn, SessionHost $host, string $model): RuntimeAgent
    {
        $session = $turn->session;

        if ($this->compactor->needsCompaction($session, $model)) {
            try {
                $this->compactor->compact($session, $turn, $model, $host->chargeReason());
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        $scope = $host->memoryScope($session);
        $recap = $this->compactor->latestRecap($session);
        $instructions = implode("\n\n", array_filter([
            $host->instructions($session),
            UntrustedContent::RULE,
            $scope !== null && $session->user_id !== null ? $this->memories->forInstructions($session, $scope) : null,
            $recap !== null ? "Summary of the earlier part of this conversation:\n{$recap}" : null,
        ]));
        $tools = $this->gate->guard($this->tools->forTurn($turn, $host), $turn, $host);
        $window = ModelCatalog::query()->where('slug', $model)->first()?->contextWindow();

        return new RuntimeAgent($instructions, $tools, $this->transcript->for($session, ContextBudget::historyTokens($window, $instructions, count($tools)), $turn->user_message_id), $host instanceof TunesModel ? $host->modelSettings($session) : new ModelSettings);
    }
}
