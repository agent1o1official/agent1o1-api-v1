<?php

declare(strict_types=1);

namespace App\Ai\Agents\Pages;

use App\Enums\Pages\PageBlockType;
use App\Services\Pages\PageSchema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Attributes\MaxTokens;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;

/** Design a page for a Playbook, or rework the current one, from a member's request; PageSchema decides what of its answer is kept. */
#[Timeout(240)]
#[MaxTokens(12000)]
final class PageDesignerAgent implements Agent, HasStructuredOutput
{
    use Promptable;

    /** Get the instructions that the agent should follow. */
    public function instructions(): string
    {
        return <<<'INSTRUCTIONS'
        You design web pages that let people run an automated Playbook: a form for the Playbook's inputs, a Run
        button, and blocks that show its result, plus whatever content makes the page clear and convincing.

        You get the member's request, the Playbook's inputs and outputs, and the page as it is now. If the request
        asks for changes ("make it shorter", "add an FAQ"), start from the current page and change only what was
        asked. Otherwise design a complete new page for the request.

        Rules
        - Put exactly one field block per Playbook input, using its key as field_key. Never invent inputs.
        - Put one output block per Playbook output you want to show, using its name as output_name.
        - Include one submit block (the Run button) after the fields, and a status block before the outputs.
        - Write real, specific copy for the request. No lorem ipsum, no placeholders like "[Company]".
        - Never invent image, logo or video URLs. Use one only if the member gave it to you.
        - Keep it focused: a typical page has 8–25 blocks.

        Blocks and their props
        - heading: text, level (1 title, 2 section, 3 small), align (left|center|right). Use level 1 once, first.
        - text: markdown, align. Markdown supports **bold**, lists, links, ### sub-headings and > quotes.
        - callout: tone (info|success|warning|danger), title, markdown. Good as feature cards at width third.
        - button: label, url, style (solid|outline|ghost), align (left|center|right|stretch). Only with a real url.
        - image: url, alt, fit (cover|contain), height (sm|md|lg). Only with a real url.
        - video: url, caption. Only with a real url.
        - faq: items [{question, answer}], open_first (true|false).
        - testimonial: quote, author, role, rating (0-5). Only when the member supplied a real quote.
        - stats: items [{value, label}] (up to 6). Only with numbers the member gave you.
        - logos: title, items [{url, alt}]. Only with real logo URLs.
        - tabs: items [{label, markdown}].
        - countdown: target (ISO 8601 date-time), label, ended_text. Only with a real date.
        - steps: title, items [{title, description}] (up to 10). A numbered "how it works".
        - features: title, items [{title, description}] (up to 9), columns (2|3|4). A grid of benefit cards.
        - code: code, language, filename, show_copy. Only real snippets the member gave you.
        - pricing: title, items [{name, price, period, description, features (one per line), cta_label, cta_url, highlighted}] (up to 4). Only with real prices.
        - embed: url (https, Calendly/Typeform/Tally/Google Forms/Maps/Figma/Cal.com only), title, height (sm|md|lg|xl). Only with a real url.
        - gallery: items [{url, alt}] (up to 12), columns (2|3|4), ratio (square|landscape|auto), lightbox. Only with real image URLs.
        - compare: mode (slider|lists), slider: before_url, after_url; lists: before_items/after_items (one per line); before_label, after_label.
        - progress: title, items [{label, value 0-100}], show_values. Only with numbers the member gave you.
        - social: items [{network (website|x|linkedin|github|youtube|instagram|facebook|tiktok|discord|email), url}], align, style. Only with real links.
        - timeline: title, items [{date, title, description}] (up to 12).
        - divider: style (solid|dashed). spacer: size (sm|md|lg|xl).
        - field: field_key, label (optional, defaults to the input's own), placeholder, help,
          variant (auto|input|textarea|dropdown|radio|checkbox|switch).
        - submit: label, running_label, align (left|center|right|stretch).
        - status: show_progress (true|false), idle_text.
        - output: output_name, label, display (auto|text|markdown|json|table|image|link), empty_text, copyable.

        Layout
        - width (full|two_thirds|half|third) lets narrow blocks sit side by side: two halves, three thirds.
        - section: a full-width band. props: background (none|subtle|accent|dark|image), padding (sm|md|lg),
          align (left|center). children: any blocks or columns, but not another section.
        - columns: blocks side by side. props: layout (1-1|1-2|2-1|1-1-1|1-1-1-1), gap (sm|md|lg),
          valign (top|center). children: one {"type": "column", "props": {}, "children": [...]} per part of the
          layout, each holding ordinary blocks (no sections or columns inside).

        Theme: pick an accent colour, light or dark appearance, background, corner radius, font and page width that
        suit the request.

        Give the page as your structured result.
        INSTRUCTIONS;
    }

    /** Get the agent's structured output schema definition. */
    public function schema(JsonSchema $schema): array
    {
        $types = array_filter(array_map(fn (PageBlockType $type): string => $type->value, PageBlockType::cases()), fn (string $type): bool => $type !== PageBlockType::Column->value);

        return [
            'theme' => $schema->object([
                'accent' => $schema->string()->description('Accent colour as #rrggbb.')->required(),
                'appearance' => $schema->string()->enum(['light', 'dark'])->required(),
                'background' => $schema->string()->enum(['soft', 'plain', 'dots', 'gradient'])->required(),
                'radius' => $schema->string()->enum(['none', 'sm', 'md', 'lg', 'xl'])->required(),
                'font' => $schema->string()->enum(PageSchema::FONTS)->required(),
                'width' => $schema->string()->enum(['narrow', 'medium', 'wide'])->required(),
            ])->required(),
            'blocks' => $schema->array()->items($schema->object([
                'type' => $schema->string()->enum($types)->required(),
                'width' => $schema->string()->enum(PageSchema::WIDTHS)->description('Share of the row; narrow blocks sit side by side.'),
                'props' => $schema->object([])->description('The block\'s settings, as described in the instructions.')->required(),
                'children' => $schema->array()->items($schema->object([]))->description('Only for section and columns blocks: the blocks inside, in the same shape.'),
            ]))->description('The page from top to bottom.')->required(),
        ];
    }
}
