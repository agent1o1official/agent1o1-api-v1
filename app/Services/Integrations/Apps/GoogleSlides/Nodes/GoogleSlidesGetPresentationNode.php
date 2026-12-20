<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleSlides\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_slides_get_presentation', category: 'google_slides')]
class GoogleSlidesGetPresentationNode extends AbstractGoogleSlidesNode
{
    public function name(): string
    {
        return 'Google Slides: Get Presentation';
    }

    public function description(): string
    {
        return 'Reads a presentation: its title and the text on each slide.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['presentation_id'],
            'properties' => [
                ...$this->credentialFields(),
                'presentation_id' => $this->presentationField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $presentation = $this->get($context, $this->presentationPath($config), $config);

        $slides = [];

        foreach ((array) ($presentation['slides'] ?? []) as $index => $slide) {
            $slides[] = [
                'number' => $index + 1,
                'slide_id' => data_get($slide, 'objectId'),
                'text' => trim($this->textOf(Cast::rows(data_get($slide, 'pageElements')))),
            ];
        }

        return [
            'presentation_id' => $presentation['presentationId'] ?? $config['presentation_id'],
            'title' => $presentation['title'] ?? null,
            'slide_count' => count($slides),
            'slides' => $slides,
        ];
    }

    /**
     * The text in a slide's shapes and tables, one line per text box.
     *
     * @param  list<array<string, mixed>>  $elements
     */
    private function textOf(array $elements): string
    {
        $lines = [];

        foreach ($elements as $element) {
            $runs = Cast::rows(data_get($element, 'shape.text.textElements'));

            foreach (Cast::rows(data_get($element, 'table.tableRows')) as $row) {
                foreach (Cast::rows(data_get($row, 'tableCells')) as $cell) {
                    array_push($runs, ...Cast::rows(data_get($cell, 'text.textElements')));
                }
            }

            $text = trim(implode('', array_map(fn (array $context): string => Cast::string(data_get($context, 'textRun.content') ?? ''), $runs)));

            if ($text !== '') {
                $lines[] = $text;
            }
        }

        return implode("\n", $lines);
    }
}
