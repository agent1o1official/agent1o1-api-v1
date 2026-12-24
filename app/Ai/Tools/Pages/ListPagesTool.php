<?php

declare(strict_types=1);

namespace App\Ai\Tools\Pages;

use App\Enums\Pages\PageAccess;
use App\Models\Pages\Page;
use App\Models\Runtime\Session;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** List the workspace's pages, the forms people use to run a Playbook, with whether each is live and its link. */
final readonly class ListPagesTool implements Tool
{
    public const string NAME = 'list_pages';

    private const int LIMIT = 50;

    /** Create a new tool instance. */
    public function __construct(private Session $session) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Lists the workspace\'s pages (forms that run a Playbook) with their ids, the Playbook each runs, whether it is live, who can open it and its public link, optionally matching a search.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $search = $request->string('search')->trim()->toString();

        $lines = Page::query()
            ->with('workflow')
            ->where('workspace_id', $this->session->workspace_id)
            ->when($search !== '', fn (Builder $query): Builder => $query->whereLike('name', '%'.addcslashes($search, '\\%_').'%'))
            ->orderBy('name')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (Page $page): string => "[{$page->id}] {$page->name} · Playbook: ".($page->workflow->name ?? 'none')
                .' · '.($page->isPublished() ? ($page->is_enabled ? 'live' : 'live but turned off') : 'draft')
                .' · '.$this->audience($page->access)
                .($page->isPubliclyAvailable() ? " · {$page->publicUrl()}" : ''));

        return $lines->isEmpty() ? 'No pages match.' : $lines->implode("\n");
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['search' => $schema->string()];
    }

    /** Say who can open a page. */
    private function audience(PageAccess $access): string
    {
        return match ($access) {
            PageAccess::Password => 'anyone with the link and password',
            default => $access->isPublic() ? 'anyone with the link' : 'workspace members',
        };
    }
}
