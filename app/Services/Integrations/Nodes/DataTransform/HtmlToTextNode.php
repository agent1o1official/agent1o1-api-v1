<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes\DataTransform;

use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use App\Services\Integrations\Web\HtmlDocument;
use InvalidArgumentException;

/**
 * Reads HTML you already have, such as an email body or a stored page, into
 * plain text or Markdown.
 */
#[AsNode(type: 'html_to_text', category: 'data-transform', icon: 'html-5')]
class HtmlToTextNode extends PureDataNode
{
    public function name(): string
    {
        return 'HTML to Text';
    }

    public function description(): string
    {
        return 'Turns HTML, such as an email body or a saved page, into clean text or Markdown, with its title and links.';
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['html'],
            'properties' => [
                'html' => Field::textarea('HTML', 'Use {{templates}} to take it from an earlier step.'),
                'base_url' => Field::advanced([...Field::text('Page address', 'Used to turn relative links into full ones.', 'https://example.com/blog/post'), 'format' => 'uri']),
                'main_content_only' => Field::advanced(Field::boolean('Main content only', 'Leave out menus, headers, footers and sidebars.', true)),
            ],
        ];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'text' => ['title' => 'Text', 'description' => 'The readable text.'],
                'markdown' => ['title' => 'Markdown', 'description' => 'The content as Markdown, keeping headings, lists, links and tables.'],
                'title' => ['title' => 'Title', 'description' => 'The page title.'],
                'links' => ['title' => 'Links', 'description' => 'Every link: text and url.'],
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $html = $this->text($config, 'html');

        if (trim($html) === '') {
            throw new InvalidArgumentException('There is no HTML to read.');
        }

        if (strlen($html) > 5 * 1024 * 1024) {
            throw new InvalidArgumentException('The HTML is too large to read.');
        }

        $document = HtmlDocument::parse($html, filled($config['base_url'] ?? null) ? Cast::string($config['base_url']) : null);
        $main = (bool) ($config['main_content_only'] ?? true);

        return ['text' => $document->text($main), 'markdown' => $document->markdown($main), 'title' => $document->title(), 'links' => $document->links($main)];
    }
}
