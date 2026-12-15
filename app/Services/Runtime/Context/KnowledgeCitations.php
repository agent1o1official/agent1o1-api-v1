<?php

declare(strict_types=1);

namespace App\Services\Runtime\Context;

use App\Enums\Runtime\MessageRole;
use App\Models\Runtime\Message;
use App\Models\Runtime\Session;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Str;

/**
 * Turn the refs a reply puts after what it took from the knowledge base into numbered sources.
 *
 * Search results and documents carry a short ref, such as [K1A2B3C]. A ref
 * the model was never given is made up, so it is dropped from the reply.
 *
 * @phpstan-type Citation array{number: int, ref: string, source: string, url: ?string, snippet: string}
 */
final readonly class KnowledgeCitations
{
    private const string MARKER = '/[ \t]*\[\s*([KD][0-9A-F]{6}(?:\s*[,;]\s*[KD][0-9A-F]{6})*)\s*\]/';

    private const string ENTRY = '/\[([KD][0-9A-F]{6})\] \[([^\]|]*)(?:\| ([^\]]+))?\] (.*?)(?=\n\n\[[KD][0-9A-F]{6}\] \[|<\/|\z)/s';

    private const int EARLIER_MESSAGES = 20;

    /** Write an entry the model can cite: its ref, source and link, then the text. */
    public static function entry(string $kind, string $id, ?string $source, ?string $url, string $text): string
    {
        $ref = $kind.strtoupper(substr(hash('sha256', $id), 0, 6));
        $name = trim(str_replace(['[', ']', '|', "\n"], ' ', $source ?? 'knowledge base'));

        return "[{$ref}] [{$name}".($url === null ? '' : '| '.str_replace([']', "\n"], '', $url))."] {$text}";
    }

    /**
     * Number the reply's refs and get the sources behind them.
     *
     * @param  list<array<mixed>>  $results  this turn's tool results
     *
     * @return array{0: string, 1: list<Citation>}
     */
    public function number(Session $session, string $text, array $results): array
    {
        if (preg_match(self::MARKER, $text) !== 1) {
            return [$text, []];
        }

        $known = $this->known($session, $results);
        $citations = [];

        $numbered = (string) preg_replace_callback(self::MARKER, function (array $match) use ($known, &$citations): string {
            $numbers = [];

            foreach (preg_split('/\s*[,;]\s*/', trim($match[1])) ?: [] as $ref) {
                if (isset($known[$ref])) {
                    $citations[$ref] ??= ['number' => count($citations) + 1, 'ref' => $ref, ...$known[$ref]];
                    $numbers[] = "[{$citations[$ref]['number']}]";
                }
            }

            return $numbers === [] ? '' : ' '.implode('', array_unique($numbers));
        }, $text);

        return [$numbered, array_values($citations)];
    }

    /**
     * Collect every entry the model was given lately, by ref.
     *
     * @param  list<array<mixed>>  $results
     *
     * @return array<string, array{source: string, url: ?string, snippet: string}>
     */
    private function known(Session $session, array $results): array
    {
        $earlier = $session->messages()->where('role', MessageRole::Assistant)->whereNotNull('tool_results')->latest()->latest('id')->limit(self::EARLIER_MESSAGES)->get()
            ->flatMap(fn (Message $message): array => $message->tool_results ?? [])->all();
        $known = [];

        foreach ([...$results, ...$earlier] as $result) {
            $output = Cast::string($result['result'] ?? '');
            preg_match_all(self::ENTRY, $output, $entries, PREG_SET_ORDER);

            foreach ($entries as $entry) {
                $known[$entry[1]] ??= ['source' => trim($entry[2]), 'url' => $entry[3] === '' ? null : $entry[3], 'snippet' => Str::limit(trim($entry[4]), 600)];
            }
        }

        return $known;
    }
}
