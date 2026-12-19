<?php

declare(strict_types=1);

namespace App\Ai\Tools\Runtime;

use App\Models\Runtime\Message;
use App\Models\Runtime\ToolCall;
use App\Models\Runtime\Turn;
use App\Services\Ai\UntrustedContent;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Web\HtmlDocument;
use App\Services\Integrations\Web\WebFetcher;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use RuntimeException;

/**
 * Read a public web page, for a model whose provider can't.
 *
 * Only an address already in the conversation opens, so text on a page or in an email can't make the model send what it knows out inside an address it made up.
 */
final readonly class ReadWebPageTool implements Tool
{
    public const string NAME = 'read_web_page';

    private const int MAX_CHARS = 30000;

    private const int LOOK_BACK = 60;

    /** @param  string  $instructions  what the turn was told, whose addresses may be opened too */
    public function __construct(private Turn $turn, private string $instructions) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Reads a public web page as text. It opens an address the person gave, one found by searching, or a link on a page you read; not one you made up.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $url = $request->string('url')->trim()->toString();
        $url = str_contains($url, '://') ? $url : "https://{$url}";

        if (! $this->isKnown($url)) {
            return 'That address isn\'t in this conversation, so it wasn\'t opened. Search for the page, or ask the person for its address.';
        }

        try {
            $page = resolve(WebFetcher::class)->page($url);
        } catch (RuntimeException $exception) {
            return "The page couldn't be read: {$exception->getMessage()}";
        }

        $text = str_contains($page['content_type'], 'html') || $page['content_type'] === '' ? HtmlDocument::parse($page['body'], $page['url'])->markdown() : $page['body'];

        return trim($text) === '' ? 'The page has no text to read; it may need a browser.' : UntrustedContent::wrap('web_page:'.$url, Str::limit(trim($text), self::MAX_CHARS, '… [the page goes on]'));
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['url' => $schema->string()->required()];
    }

    /** Determine whether the conversation has this address, or the site when it is only its front page. */
    private function isKnown(string $url): bool
    {
        $address = $this->bare($url);
        $said = $this->instructions."\n"
            .Message::query()->where('session_id', $this->turn->session_id)->latest()->limit(self::LOOK_BACK)->pluck('content')->map(Cast::string(...))->implode("\n")."\n"
            .ToolCall::query()->where('session_id', $this->turn->session_id)->whereNotNull('result')->latest()->limit(self::LOOK_BACK)->pluck('result')->map(Cast::string(...))->implode("\n");

        return $address !== '' && preg_match('~(?<![\w.-])(?:www\.)?'.preg_quote($address, '~').'/?(?![\w/?&=%#-]|\.\w)~i', str_replace(['&amp;', '\\/'], ['&', '/'], $said)) === 1;
    }

    /** Get an address without its scheme, www and closing slash. */
    private function bare(string $url): string
    {
        return rtrim((string) preg_replace('~^https?://(?:www\.)?~i', '', $url), '/');
    }
}
