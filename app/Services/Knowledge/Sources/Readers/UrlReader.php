<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Sources\Readers;

use App\Contracts\Knowledge\KnowledgeReader;
use App\Data\Knowledge\KnowledgeBatch;
use App\Data\Knowledge\KnowledgeDocument;
use App\Models\Knowledge\KnowledgeSource;
use App\Services\Http\SafeHttp;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Str;
use RuntimeException;

/** Read one web page as text; redirects are followed only to public addresses. */
final readonly class UrlReader implements KnowledgeReader
{
    public function __construct(
        private SafeHttp $http,
    ) {}

    public function configRules(): array
    {
        return ['config.url' => ['required', 'url:http,https', 'max:2000']];
    }

    /** Read the page; it is the whole source, so nothing else is kept. */
    public function read(KnowledgeSource $source, int $limit): KnowledgeBatch
    {
        $url = Cast::string($source->config['url'] ?? '');
        $response = $this->http->send('GET', $url, timeoutSeconds: 20);

        if ($response->failed()) {
            throw new RuntimeException("The page answered with HTTP {$response->status()}.");
        }

        $body = $this->utf8($response->body(), $response->header('Content-Type'));

        if (str_starts_with($body, '%PDF') || str_contains(substr($body, 0, 8000), "\0")) {
            throw new RuntimeException('That address is a file, not a page of text. Upload it as a text or Markdown file instead.');
        }

        $isHtml = Str::contains($response->header('Content-Type'), 'html') || Str::contains(Str::lower(Str::substr($body, 0, 500)), '<html');
        preg_match('/<title[^>]*>(.*?)<\/title>/is', $body, $title);

        return new KnowledgeBatch([new KnowledgeDocument('page', html_entity_decode(trim($title[1] ?? '')) ?: $source->name, $isHtml ? $this->text($body) : $body, $url)], complete: true);
    }

    /** Convert a page in another character set to UTF-8, by what its header or markup declares. */
    private function utf8(string $body, string $contentType): string
    {
        if (preg_match('/charset\s*=\s*["\']?([A-Za-z0-9_-]+)/i', $contentType.' '.substr($body, 0, 2000), $declared) !== 1 || strcasecmp($declared[1], 'utf-8') === 0) {
            return $body;
        }

        $encoding = array_find(mb_list_encodings(), fn (string $known): bool => strcasecmp($known, $declared[1]) === 0);

        return $encoding === null ? $body : (string) mb_convert_encoding($body, 'UTF-8', $encoding);
    }

    /** Turn a page's HTML into its readable text, without the head, scripts and navigation. */
    private function text(string $html): string
    {
        $html = preg_replace('#<(head|script|style|noscript|svg|nav|footer|header)\b[^>]*>.*?</\1>#is', ' ', $html) ?? $html;
        $html = preg_replace('#<(br|/p|/div|/h[1-6]|/li|/tr|/section|/article)\b[^>]*>#i', "\n\n", $html) ?? $html;
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5);
        $text = preg_replace('/[ \t]+/', ' ', $text) ?? $text;

        return trim(preg_replace('/\n\s*\n+/', "\n\n", $text) ?? $text);
    }
}
