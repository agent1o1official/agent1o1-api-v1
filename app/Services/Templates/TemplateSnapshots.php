<?php

declare(strict_types=1);

namespace App\Services\Templates;

use App\Models\Agents\Agent;
use App\Models\Pages\Page;
use App\Models\Workflows\Workflow;
use App\Services\Agents\Versions\AgentSnapshots;
use App\Services\Integrations\Nodes\Cast;

/**
 * What a template keeps of a Playbook, an agent or a page: the draft as its editor sees it, with every connected account and token taken out, so a template never carries an account anywhere.
 */
final readonly class TemplateSnapshots
{
    /** Settings that point at an account or hold a secret, dropped wherever they appear. */
    private const array PRIVATE_KEYS = ['credential_id', 'access_token', 'api_key', 'secret', 'password', 'token'];

    public function __construct(private AgentSnapshots $agents) {}

    /**
     * Take a Playbook's draft graph.
     *
     * @return array<string, mixed>
     */
    public function workflow(Workflow $workflow): array
    {
        return ['graph' => $this->scrub($workflow->editorGraph()), 'input_schema' => $workflow->input_schema];
    }

    /**
     * Take an agent's draft, with how it looks.
     *
     * @return array<string, mixed>
     */
    public function agent(Agent $agent): array
    {
        return Cast::array($this->scrub([...$this->agents->draft($agent), 'icon' => $agent->icon, 'color' => $agent->color]));
    }

    /**
     * Take a page's draft layout and theme.
     *
     * @return array<string, mixed>
     */
    public function page(Page $page): array
    {
        return $page->content;
    }

    /**
     * Get content given for a template without its private settings.
     *
     * @param  array<string, mixed>  $content
     *
     * @return array<string, mixed>
     */
    public function clean(array $content): array
    {
        return Cast::array($this->scrub($content));
    }

    /**
     * Drop private settings at every depth.
     *
     * @param  array<array-key, mixed>  $value
     *
     * @return array<array-key, mixed>
     */
    private function scrub(array $value): array
    {
        $clean = [];

        foreach ($value as $key => $item) {
            if (is_string($key) && in_array($key, self::PRIVATE_KEYS, true)) {
                continue;
            }

            $clean[$key] = is_array($item) ? $this->scrub($item) : $item;
        }

        return array_is_list($value) ? array_values($clean) : $clean;
    }
}
