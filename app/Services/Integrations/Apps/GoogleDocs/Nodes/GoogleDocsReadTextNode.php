<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleDocs\Nodes;

use App\Contracts\Integrations\SupportsTriggerMode;
use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\ActsAsTrigger;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use Illuminate\Support\Str;

#[AsNode(type: 'google_docs_read_text', category: 'google_docs')]
class GoogleDocsReadTextNode extends AbstractGoogleDocsNode implements SupportsTriggerMode
{
    use ActsAsTrigger;

    private const int MAX_CHARS = 200_000;

    public function name(): string
    {
        return 'Google Docs: Read Text';
    }

    public function description(): string
    {
        return 'Reads a document as plain text, including the text in its tables.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['document_id'],
            'properties' => [
                ...$this->credentialFields(),
                'document_id' => Field::dynamic('Document', 'google_docs.documents', 'Pick a document, or enter its ID from the URL.', '1AbCdEfGhIjKlMnOp'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $document = $this->get($context, '/documents/'.rawurlencode(Cast::string($config['document_id'])), $config);
        $text = $this->textOf(Cast::rows(data_get($document, 'body.content')));

        return [
            'document_id' => $document['documentId'] ?? $config['document_id'],
            'title' => $document['title'] ?? null,
            'revision_id' => $document['revisionId'] ?? null,
            'text' => Str::limit($text, self::MAX_CHARS, ''),
            'truncated' => mb_strlen($text) > self::MAX_CHARS,
        ];
    }

    /**
     * Where the item list sits in execute()'s output: the output is the one
     * item, so there is no list.
     */
    protected function triggerItemsPath(): ?string
    {
        return null;
    }

    /**
     * The document itself, as one item, once it has a revision.
     */
    public function triggerItems(array $output, array $config): array
    {
        return isset($output['revision_id']) && $output['revision_id'] !== '' ? [$output] : [];
    }

    /**
     * Each revision of the document is a new item.
     */
    public function triggerItemId(array $item): string
    {
        return isset($item['revision_id']) ? Cast::string($item['document_id'] ?? '').':'.Cast::string($item['revision_id']) : '';
    }

    /**
     * The name shown in Triggers & Events.
     */
    public function triggerName(): string
    {
        return 'Google Docs: Document updated';
    }

    /**
     * The description shown in Triggers & Events.
     */
    public function triggerDescription(): string
    {
        return 'Starts the flow when a document is edited, with its new text. Use "Group events" to wait for a pause in typing.';
    }

    /**
     * Docs saves as people type: a poll without push every ten minutes keeps
     * the cost low, and a push event brings it forward.
     */
    public function triggerPollMinutes(): int
    {
        return 10;
    }

    /**
     * The text of a document body's elements: paragraphs, then table cells
     * row by row (cells tab-separated), nested tables included.
     *
     * @param  list<array<string, mixed>>  $elements
     */
    private function textOf(array $elements): string
    {
        $text = '';

        foreach ($elements as $element) {
            if (isset($element['paragraph'])) {
                foreach (Cast::rows(data_get($element, 'paragraph.elements')) as $part) {
                    $text .= Cast::string(data_get($part, 'textRun.content'));
                }
            } elseif (isset($element['table'])) {
                foreach ((array) (data_get($element, 'table.tableRows') ?? []) as $row) {
                    $cells = array_map(
                        fn (array $cell): string => trim($this->textOf(Cast::rows($cell['content'] ?? []))),
                        Cast::rows(data_get($row, 'tableCells')),
                    );

                    $text .= implode("\t", $cells)."\n";
                }
            }
        }

        return $text;
    }
}
