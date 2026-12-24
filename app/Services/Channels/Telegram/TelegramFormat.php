<?php

declare(strict_types=1);

namespace App\Services\Channels\Telegram;

/**
 * Turn the Markdown a reply is written in into Telegram HTML, which only needs `<`, `>` and `&` escaped, unlike MarkdownV2.
 *
 * It covers what replies use: code blocks and inline code, bold, italic,
 * strikethrough, links, headings, quotes and bullet lists; anything else is
 * shown as written. Text is escaped before any tag is added, so nothing a
 * reply quotes becomes markup. Telegram refuses tags that overlap, which
 * `***both***` can produce; the driver then sends the text plain.
 */
final class TelegramFormat
{
    /**
     * Get the Markdown as Telegram HTML.
     */
    public static function html(string $markdown): string
    {
        $kept = [];
        $keep = function (string $html) use (&$kept): string {
            $kept[] = $html;

            return "\u{0}".(count($kept) - 1)."\u{0}";
        };

        $text = str_replace("\u{0}", '', $markdown);

        $text = (string) preg_replace_callback('/```([\w+#.-]*)[^\S\n]*\n?(.*?)(?:```|$)/s', function (array $match) use ($keep): string {
            $language = $match[1] === '' ? '' : ' class="language-'.self::escape($match[1]).'"';

            return $keep("<pre><code{$language}>".self::escape(rtrim($match[2], "\n")).'</code></pre>');
        }, $text);

        $text = (string) preg_replace_callback('/`([^`\n]+)`/', fn (array $match): string => $keep('<code>'.self::escape($match[1]).'</code>'), $text);
        $text = self::escape($text);
        $text = (string) preg_replace_callback('/\[([^\]\n]+)\]\((https?:\/\/[^)\s]+)\)/', fn (array $match): string => $keep('<a href="'.str_replace('"', '&quot;', $match[2]).'">').$match[1].$keep('</a>'), $text);

        $text = (string) preg_replace('/^#{1,6}[ \t]+(.+?)[ \t#]*$/m', '<b>$1</b>', $text);
        $text = (string) preg_replace('/\*\*(?=\S)(.+?)(?<=\S)\*\*/s', '<b>$1</b>', $text);
        $text = (string) preg_replace('/(?<![\w_])__(?=\S)(.+?)(?<=\S)__(?![\w_])/s', '<b>$1</b>', $text);
        $text = (string) preg_replace('/~~(?=\S)(.+?)(?<=\S)~~/s', '<s>$1</s>', $text);
        $text = (string) preg_replace('/^([ \t]*)[*-][ \t]+/m', '$1• ', $text);
        $text = (string) preg_replace('/(?<![\w*])\*(?=[^\s*])([^*\n]+?)(?<=\S)\*(?![\w*])/', '<i>$1</i>', $text);
        $text = (string) preg_replace('/(?<![\w_])_(?=[^\s_])([^_\n]+?)(?<=\S)_(?![\w_])/', '<i>$1</i>', $text);
        $text = (string) preg_replace_callback('/(?:^&gt;[ \t]?.*(?:\n|$))+/m', function (array $match): string {
            $quoted = (string) preg_replace('/^&gt;[ \t]?/m', '', rtrim($match[0], "\n"));

            return "<blockquote>{$quoted}</blockquote>".(str_ends_with($match[0], "\n") ? "\n" : '');
        }, $text);

        return (string) preg_replace_callback("/\u{0}(\d+)\u{0}/", fn (array $match): string => $kept[(int) $match[1]], $text);
    }

    /**
     * Escape the only characters Telegram HTML reads as markup.
     */
    public static function escape(string $text): string
    {
        return str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $text);
    }
}
