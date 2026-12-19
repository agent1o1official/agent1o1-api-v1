<?php

declare(strict_types=1);

namespace App\Services\Pages;

use App\Enums\Pages\PageAccess;
use App\Enums\Pages\PageBlockType;
use App\Models\Pages\Page;
use App\Models\Workflows\Workflow;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Workflows\WorkflowInterface;

/**
 * A page as the person using it gets it: its blocks, each field carrying the input it fills in, and nothing about the Playbook behind it.
 *
 * A field for an input the Playbook no longer has is left out. The badge is
 * shown when the plan can't hide it, whatever the theme says.
 */
final readonly class PagePresenter
{
    public function __construct(
        private WorkflowInterface $interface,
        private PageBranding $branding,
    ) {}

    /**
     * Present the content of one version of the page.
     *
     * @param  array{blocks: array<int, array<string, mixed>>, theme: array<string, mixed>}  $content
     *
     * @return array<string, mixed>
     */
    public function present(Page $page, array $content, bool $locked = false): array
    {
        $branding = $this->branding->for($page, $content);
        $view = [
            'name' => $page->name,
            'description' => $page->description,
            'workspace_name' => $page->workspace->name,
            'theme' => [...$content['theme'], 'show_branding' => $branding['show']],
            'branding' => $branding,
            'locked' => $locked,
            'requires_password' => $page->access === PageAccess::Password,
            'blocks' => [],
        ];

        if ($locked || ! $page->workflow instanceof Workflow || $page->workflow->trashed()) {
            return $view;
        }

        $fields = collect($this->interface->describe($page->workflow)['fields'])->keyBy('key')->all();
        $view['blocks'] = $this->withFields($content['blocks'], $fields);

        return $view;
    }

    /**
     * Attach each field's input, dropping fields for inputs that are gone.
     *
     * @param  array<int, array<string, mixed>>  $blocks
     * @param  array<array-key, array<string, mixed>>  $fields
     *
     * @return list<array<string, mixed>>
     */
    private function withFields(array $blocks, array $fields): array
    {
        $presented = [];

        foreach ($blocks as $block) {
            if ($block['type'] === PageBlockType::Field->value) {
                $field = $fields[Cast::string(Cast::array($block['props'] ?? null)['field_key'] ?? '')] ?? null;

                if ($field === null) {
                    continue;
                }

                $block['field'] = $field;
            }

            if (isset($block['children'])) {
                $block['children'] = $this->withFields(Cast::rows($block['children']), $fields);
            }

            $presented[] = $block;
        }

        return $presented;
    }
}
