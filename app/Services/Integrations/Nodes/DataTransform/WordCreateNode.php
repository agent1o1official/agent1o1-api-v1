<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes\DataTransform;

use App\Data\Integrations\NodeContext;
use App\Services\Artifacts\DocumentRenderer;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Nodes\FilePayload;
use App\Services\Integrations\Registry\AsNode;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Makes a Word document from Markdown: a proposal, a contract draft, meeting
 * notes, a report someone will keep editing. The title, when given, becomes
 * the document's first heading.
 *
 * Built by `DocumentRenderer::docx()`: raw HTML in the Markdown is stripped,
 * so text from an earlier step can't smuggle markup into the file.
 */
#[AsNode(type: 'word_create', category: 'data-transform', icon: 'doc-01')]
class WordCreateNode extends PureDataNode
{
    private const int MAX_CHARACTERS = 1000000;

    public function name(): string
    {
        return 'Create Word Document';
    }

    public function description(): string
    {
        return 'Makes a Word document (.docx) from Markdown, such as a proposal, meeting notes or a report people will keep editing.';
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['content'],
            'properties' => [
                'content' => Field::textarea('Content', 'Markdown: headings, lists, tables, bold and links. Use {{templates}} to build it from earlier steps.'),
                'title' => Field::text('Title', 'Shown as the first heading and used for the file name.', 'Project proposal'),
            ],
        ];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'file' => ['title' => 'Word file', 'description' => 'The .docx file: filename, mime_type, size and content_base64. Attach it with {{ nodes.doc.file }}.'],
                'size' => ['title' => 'Size', 'description' => 'The file size in bytes.'],
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $content = $this->text($config, 'content');

        if (trim($content) === '') {
            throw new InvalidArgumentException('There is nothing to put in the document.');
        }

        if (mb_strlen($content) > self::MAX_CHARACTERS) {
            throw new InvalidArgumentException('The content is too long for one document.');
        }

        $title = trim(Cast::string($config['title'] ?? ''));
        $markdown = $title !== '' ? '# '.str_replace("\n", ' ', $title)."\n\n".$content : $content;

        try {
            $bytes = resolve(DocumentRenderer::class)->docx($markdown);
        } catch (Throwable $exception) {
            throw new InvalidArgumentException('The document could not be made from that content: '.$exception->getMessage(), $exception->getCode(), $exception);
        }

        $file = FilePayload::make($bytes, (Str::slug($title) ?: 'document').'.docx', DocumentRenderer::FORMATS['docx']);

        return ['file' => $file, 'size' => $file['size']];
    }
}
