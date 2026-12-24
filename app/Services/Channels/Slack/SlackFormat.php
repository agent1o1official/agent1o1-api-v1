<?php

declare(strict_types=1);

namespace App\Services\Channels\Slack;

/**
 * Turn the Markdown a reply is written in into Slack's own markup, mrkdwn.
 *
 * It covers what replies use: bold, italic, strikethrough, links, headings
 * and starred lists; code, quotes and anything else are the same in both. Text
 * is escaped, so nothing a reply quotes can ping a channel (`<!channel>`);
 * only links and a mention of one person are kept as written for Slack.
 */
final class SlackFormat
{
    /**
     * Get the Markdown as mrkdwn.
     */
    public static function mrkdwn(string $markdown): string
    {
        $kept = [];
        $keep = function (string $markup) use (&$kept): string {
            $kept[] = $markup;

            return "\u{0}".(count($kept) - 1)."\u{0}";
        };

        $text = str_replace("\u{0}", '', $markdown);
        $text = (string) preg_replace_callback('/```(?:[\w+#.-]*\n)?(.*?)(?:```|$)/s', fn (array $match): string => $keep("```\n".self::escape(rtrim($match[1], "\n"))."\n```"), $text);
        $text = (string) preg_replace_callback('/`([^`\n]+)`/', fn (array $match): string => $keep('`'.self::escape($match[1]).'`'), $text);
        $text = (string) preg_replace_callback('/<(?:@[UW][A-Z0-9]+|https?:\/\/[^>\s|]+(?:\|[^>\n]+)?)>/', fn (array $match): string => $keep($match[0]), $text);
        $text = (string) preg_replace_callback('/\[([^\]\n]+)\]\((https?:\/\/[^)\s]+)\)/', fn (array $match): string => $keep('<'.self::escape($match[2]).'|'.self::escape(str_replace(['**', '|'], ['', '/'], $match[1])).'>'), $text);
        $text = self::escape($text);

        $text = (string) preg_replace('/^([ \t]*)\*[ \t]+/m', '$1• ', $text);
        $text = (string) preg_replace_callback('/^#{1,6}[ \t]+(.+?)[ \t#]*$/m', fn (array $match): string => $keep('*').str_replace('**', '', $match[1]).$keep('*'), $text);
        $text = (string) preg_replace_callback('/\*\*(?=\S)(.+?)(?<=\S)\*\*/s', fn (array $match): string => $keep('*').$match[1].$keep('*'), $text);
        $text = (string) preg_replace_callback('/(?<![\w_])__(?=\S)(.+?)(?<=\S)__(?![\w_])/s', fn (array $match): string => $keep('*').$match[1].$keep('*'), $text);
        $text = (string) preg_replace('/~~(?=\S)(.+?)(?<=\S)~~/s', '~$1~', $text);
        $text = (string) preg_replace('/(?<![\w*])\*(?=[^\s*])([^*\n]+?)(?<=\S)\*(?![\w*])/', '_$1_', $text);

        // What was kept can itself hold something kept earlier, like code in a link.
        while (str_contains($text, "\u{0}")) {
            $text = (string) preg_replace_callback("/\u{0}(\d+)\u{0}/", fn (array $match): string => $kept[(int) $match[1]], $text);
        }

        return $text;
    }

    /**
     * Escape the characters Slack reads as markup.
     */
    public static function escape(string $text): string
    {
        return str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $text);
    }
}
