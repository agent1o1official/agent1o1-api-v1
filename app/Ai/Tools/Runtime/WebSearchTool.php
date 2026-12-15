<?php

declare(strict_types=1);

namespace App\Ai\Tools\Runtime;

use App\Actions\Billing\DeductCredits;
use App\Models\Runtime\Turn;
use App\Services\Ai\UntrustedContent;
use App\Services\Ai\Usage\CreditMeter;
use App\Services\Runtime\Web\WebSearcher;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Throwable;

/** Search the web, for a model whose provider has no search of its own. */
final readonly class WebSearchTool implements Tool
{
    public const string NAME = 'web_search';

    public function __construct(private Turn $turn) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Searches the web and gives the best results with their addresses. Use it for anything recent, or that you aren\'t sure of, and say which pages you used.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $query = $request->string('query')->trim()->toString();

        if ($query === '') {
            return 'Say what to search for.';
        }

        try {
            $results = resolve(WebSearcher::class)->search($query, $request->boolean('news'));
        } catch (Throwable $exception) {
            report($exception);

            return 'The search didn\'t work just now. Say so rather than guessing.';
        }

        $this->charge($request->toolCallId());

        return $results === [] ? 'No results.' : UntrustedContent::wrap('web_search', implode("\n\n", array_map(fn (array $result): string => "{$result['title']}\n{$result['url']}\n{$result['content']}", $results)));
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['query' => $schema->string()->required(), 'news' => $schema->boolean()->description('Only recent news.')];
    }

    /** Charge the search on its tool call. */
    private function charge(?string $toolCallId): void
    {
        $call = $toolCallId === null ? null : $this->turn->toolCalls()->where('tool_call_id', $toolCallId)->first();
        $credits = resolve(CreditMeter::class)->nodeRun('tavily_search');

        if ($call !== null && $credits > 0) {
            resolve(DeductCredits::class)->handle($this->turn->session->workspace, $credits, $call, 'Web search');
        }
    }
}
