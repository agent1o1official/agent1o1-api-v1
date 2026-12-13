<?php

declare(strict_types=1);

namespace App\Ai\Tools\Runtime;

use App\Enums\Runtime\ToolCallStatus;
use App\Models\Runtime\Session;
use App\Models\Runtime\ToolCall;
use App\Services\Ai\UntrustedContent;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Read a stored tool result the history showed cut short, without running the tool again. */
final readonly class ReadToolResultTool implements Tool
{
    public const string NAME = 'read_tool_result';

    public const int DEFAULT_LENGTH = 8000;

    public const int MAX_LENGTH = 20000;

    public function __construct(private Session $session) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Reads the full result of a tool call made earlier in this conversation, when the history shows it cut short. Pass the tool_call_id the cut-short note names, and an offset to read further into a long result. This only reads the stored result: it never runs the tool again.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $offset = max(0, $request->integer('offset'));
        $length = min(self::MAX_LENGTH, max(1, $request->integer('length', self::DEFAULT_LENGTH)));
        $call = ToolCall::query()->where('session_id', $this->session->id)->where('tool_call_id', $request->string('tool_call_id')->toString())->where('status', ToolCallStatus::Succeeded)->latest()->first();

        if (! $call instanceof ToolCall || $call->result === null) {
            return 'No earlier tool result in this conversation has that tool_call_id.';
        }

        $total = mb_strlen($call->result);

        if ($offset >= $total) {
            return "The offset is past the end of the result, which is {$total} characters long.";
        }

        $end = min($total, $offset + $length);
        $note = $end < $total ? "Characters {$offset}-{$end} of {$total}. Call ".self::NAME." again with offset {$end} to read on." : "Characters {$offset}-{$end} of {$total}: the end of the result.";

        return $note."\n".UntrustedContent::wrap("tool_result:{$call->tool}", mb_substr($call->result, $offset, $end - $offset));
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'tool_call_id' => $schema->string()->required(),
            'offset' => $schema->integer()->min(0),
            'length' => $schema->integer()->min(1)->max(self::MAX_LENGTH),
        ];
    }
}
