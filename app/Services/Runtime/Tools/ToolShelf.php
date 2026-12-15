<?php

declare(strict_types=1);

namespace App\Services\Runtime\Tools;

use App\Ai\Tools\Runtime\FindActionsTool;
use App\Models\Runtime\Session;
use App\Models\Runtime\ToolCall;
use App\Services\Integrations\Nodes\Cast;
use Closure;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\PendingStep;
use Laravel\Ai\Tools\ToolNameResolver;

/**
 * Keep a turn's many app actions off the model's list until it looks for them, so each call carries only the ones in use.
 *
 * What was found earlier in the conversation stays found: the searches are replayed in order, which also keeps the list steady for prompt caching.
 */
final class ToolShelf
{
    private const int RESULTS = 12;

    private const int REPLAYED_SEARCHES = 8;

    /** @var array<string, Tool> */
    private array $shelved = [];

    /** @var array<string, true> */
    private array $found = [];

    /** @param  list<Tool>  $tools */
    public function __construct(array $tools, Session $session)
    {
        foreach ($tools as $tool) {
            $this->shelved[ToolNameResolver::resolve($tool)] = $tool;
        }

        $searches = ToolCall::query()->where('session_id', $session->id)->where('tool', FindActionsTool::NAME)->latest()->latest('id')->limit(self::REPLAYED_SEARCHES)->get()->reverse();

        foreach ($searches as $search) {
            $this->find(Cast::string($search->arguments['query'] ?? ''));
        }
    }

    /**
     * Find the actions that best match some words and put them on the model's list.
     *
     * @return array<string, string> what each does, by name
     */
    public function find(string $query): array
    {
        $words = array_unique(array_filter(preg_split('/[^\p{L}\p{N}]+/u', Str::lower($query)) ?: [], fn (string $word): bool => mb_strlen($word) > 1));
        $scores = [];

        foreach ($this->shelved as $name => $tool) {
            $inName = explode('_', Str::lower($name));
            $description = Str::lower((string) $tool->description());
            $score = 0;

            foreach ($words as $word) {
                $stem = rtrim($word, 's');
                $score += match (true) {
                    array_any($inName, fn (string $part): bool => rtrim($part, 's') === $stem) => 5,
                    str_contains($description, $stem) => 1,
                    default => 0,
                };
            }

            if ($score > 0) {
                $scores[$name] = $score;
            }
        }

        arsort($scores);
        $matches = [];

        foreach (array_slice(array_keys($scores), 0, self::RESULTS) as $name) {
            $this->found[$name] = true;
            $matches[$name] = Str::limit((string) $this->shelved[$name]->description(), 160);
        }

        return $matches;
    }

    /** Give the step the actions found so far, after the tools it always has. */
    public function handle(PendingStep $step, Closure $next): mixed
    {
        $always = [];
        $found = [];

        foreach ($step->tools as $tool) {
            $name = $tool instanceof Tool ? ToolNameResolver::resolve($tool) : null;

            if ($name === null || ! isset($this->shelved[$name])) {
                $always[] = $tool;
            } elseif (isset($this->found[$name])) {
                $found[$name] = $tool;
            }
        }

        return $next($step->withTools([...$always, ...array_values(array_filter(array_map(fn (string $name): mixed => $found[$name] ?? null, array_keys($this->found))))]));
    }
}
