<?php

declare(strict_types=1);

namespace App\Ai\Tools\Runtime;

use App\Models\Runtime\Turn;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Runtime\Sandbox\Sandboxes;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Throwable;

/** Run code on the session's own cloud computer. */
final readonly class RunCodeTool implements Tool
{
    public const string NAME = 'run_code';

    private const array LANGUAGES = ['python', 'js', 'bash'];

    public function __construct(private Turn $turn) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        $hosts = Cast::strings(config()->array('runtime.sandbox.allowed_hosts'));
        $internet = $hosts === [] ? 'no internet access, so nothing can be downloaded or installed' : 'internet access only to '.implode(', ', $hosts);

        return "Runs code on your own cloud computer for this conversation (Linux, {$internet}, Python with pandas, numpy and matplotlib). Use it for calculations, data analysis, charts, converting files or anything easier in code. Files under /home/user and Python variables stay between runs while the computer is in use. Print what you need to see.";
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $language = in_array($request->string('language', 'python')->toString(), self::LANGUAGES, true) ? $request->string('language', 'python')->toString() : 'python';
        $call = $request->toolCallId() === null ? null : $this->turn->toolCalls()->where('tool_call_id', $request->toolCallId())->first();

        try {
            [$result, $fresh] = resolve(Sandboxes::class)->run($this->turn->session, $language, $request->string('code')->toString(), $call);
        } catch (Throwable $exception) {
            report($exception);

            return "The code couldn't run: the computer is unavailable right now. Try again shortly.";
        }

        $max = config()->integer('runtime.sandbox.max_output_chars');

        return json_encode(array_filter([
            'note' => $fresh ? 'This was a fresh computer: files and variables from earlier runs are gone.' : null,
            'stdout' => Str::limit($result->stdout, $max, "\n…(output cut)"),
            'stderr' => Str::limit($result->stderr, intdiv($max, 4), "\n…(output cut)"),
            'results' => array_map(fn (string $value): string => Str::limit($value, intdiv($max, 4)), $result->results),
            'error' => $result->error,
            'seconds' => $result->seconds,
        ], fn (mixed $value): bool => ! in_array($value, [null, '', []], true)), JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}';
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'code' => $schema->string()->required(),
            'language' => $schema->string()->enum(self::LANGUAGES)->description('Defaults to python.'),
        ];
    }
}
