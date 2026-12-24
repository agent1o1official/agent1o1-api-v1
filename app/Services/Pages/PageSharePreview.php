<?php

declare(strict_types=1);

namespace App\Services\Pages;

use App\Enums\Pages\PageAccess;
use App\Enums\Pages\PageBlockType;
use App\Models\Pages\Page;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Str;

/**
 * What a link to a page shows when pasted into a chat app or a post: the title, description and image of its card, as the owner set them or else worked out from the live page.
 *
 * The card needs no password, so a password page's blocks are never read for it.
 *
 * @phpstan-type Preview array{title: string, description: string, image_url: ?string, theme_color: string, site_name: string, noindex: bool}
 */
final readonly class PageSharePreview
{
    public const int DESCRIPTION_LENGTH = 200;

    /**
     * Get the card.
     *
     * @return Preview
     */
    public function for(Page $page): array
    {
        $content = $page->published_content ?? $page->content;
        $workspace = $page->workspace->name;
        $blocks = $page->access === PageAccess::Password ? [] : PageSchema::flatten($content['blocks']);

        return [
            'title' => filled($page->share_title) ? Cast::string($page->share_title) : $page->name,
            'description' => filled($page->share_description) ? Cast::string($page->share_description) : ($this->firstParagraph($blocks) ?? "A page by {$workspace}. Fill it in to get your result in moments."),
            'image_url' => filled($page->share_image_url) ? Cast::string($page->share_image_url) : $this->image($content['theme'], $blocks),
            'theme_color' => Cast::string($content['theme']['accent'] ?? ''),
            'site_name' => $workspace,
            'noindex' => $page->hide_from_search,
        ];
    }

    /**
     * Get the first paragraph of text on the page.
     *
     * @param  array<int, array<string, mixed>>  $blocks
     */
    private function firstParagraph(array $blocks): ?string
    {
        foreach ($blocks as $block) {
            if ($block['type'] !== PageBlockType::Text->value) {
                continue;
            }

            $text = $this->plain(Cast::string(Cast::array($block['props'] ?? null)['markdown'] ?? ''));

            if ($text !== '') {
                return Str::limit($text, self::DESCRIPTION_LENGTH, '…', preserveWords: true);
            }
        }

        return null;
    }

    /**
     * Get the page's cover or first image.
     *
     * @param  array<string, mixed>  $theme
     * @param  array<int, array<string, mixed>>  $blocks
     */
    private function image(array $theme, array $blocks): ?string
    {
        if (filled($theme['cover_url'] ?? null)) {
            return Cast::string($theme['cover_url']);
        }

        foreach ($blocks as $block) {
            $url = Cast::string(Cast::array($block['props'] ?? null)['url'] ?? '');

            if ($block['type'] === PageBlockType::Image->value && $url !== '') {
                return $url;
            }
        }

        return null;
    }

    /** Turn markdown into the plain sentence a link card shows, without headings. */
    private function plain(string $markdown): string
    {
        $text = preg_replace(['/^\s{0,3}#{1,6}\s.*$/m', '/!\[[^\]]*\]\([^)]*\)/', '/\[([^\]]*)\]\([^)]*\)/', '/^\s{0,3}(>|[-*+]|\d+[.)])\s+/m', '/[*_`~]+/'], ['', '', '$1', '', ''], $markdown) ?? '';

        return trim((string) preg_replace('/\s+/', ' ', $text));
    }
}
