<?php

declare(strict_types=1);

namespace App\Services\Runtime\Context;

use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Ai\Tools\Runtime\FindActionsTool;
use App\Ai\Tools\Runtime\NodeTool;
use App\Ai\Tools\Runtime\ReadWebPageTool;
use App\Ai\Tools\Runtime\WebSearchTool;
use App\Contracts\Runtime\ContinuesLongWork;
use App\Contracts\Runtime\SessionHost;
use App\Contracts\Runtime\TunesModel;
use App\Data\Runtime\ModelSettings;
use App\Models\Ai\ModelCatalog;
use App\Models\Runtime\Session;
use App\Models\Runtime\Turn;
use App\Services\Ai\UntrustedContent;
use App\Services\Runtime\Loop\TurnClock;
use App\Services\Runtime\Memory\MemoryStore;
use App\Services\Runtime\Safety\ToolGate;
use App\Services\Runtime\Tools\ToolRegistry;
use App\Services\Runtime\Tools\ToolShelf;
use App\Services\Runtime\Web\WebSearcher;
use Laravel\Ai\Contracts\Tool;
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
        $offered = $this->tools->forTurn($turn, $host);
        $tools = $this->gate->guard($offered, $turn, $host);
        $shelf = $this->shelfFor($offered, $tools, $session);
        $listed = $shelf instanceof ToolShelf ? config()->integer('runtime.context.shelve_tools_above') : count($tools);
        $tools = $shelf instanceof ToolShelf ? [...$tools, new FindActionsTool($shelf)] : $tools;
        $window = ModelCatalog::query()->where('slug', $model)->first()?->contextWindow();

        return new RuntimeAgent($instructions, $tools, $this->transcript->for($session, ContextBudget::historyTokens($window, $instructions, $listed), $turn->user_message_id), $host instanceof TunesModel ? $host->modelSettings($session) : new ModelSettings,
            $shelf,
            $host instanceof ContinuesLongWork && $turn->continuations < config()->integer('runtime.max_continuations') ? new TurnClock(config()->integer('runtime.stretch_seconds')) : null,
            WebSearcher::isAvailable() ? new WebSearchTool($turn) : null,
            new ReadWebPageTool($turn, $instructions),
        );
    }

    /**
     * Shelve the app actions when there are too many tools to list on every call.
     *
     * @param  list<Tool>  $offered
     * @param  list<Tool>  $tools  the same tools, guarded
     */
    private function shelfFor(array $offered, array $tools, Session $session): ?ToolShelf
    {
        if (count($offered) <= config()->integer('runtime.context.shelve_tools_above')) {
            return null;
        }

        $actions = array_values(array_filter($tools, fn (int $index): bool => $offered[$index] instanceof NodeTool, ARRAY_FILTER_USE_KEY));

        return $actions === [] ? null : new ToolShelf($actions, $session);
    }
}
