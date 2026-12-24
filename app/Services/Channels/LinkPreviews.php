<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Contracts\Channels\PreviewsLinks;
use App\Data\Channels\LinkPreview;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Str;

/** Preview links into the app: /{workspace}/{section}/{id}, only for the workspace the chat belongs to. */
#[Singleton]
final class LinkPreviews
{
    /** @var array<string, PreviewsLinks> */
    private array $sections = [];

    /** Add an area. */
    public function register(PreviewsLinks $previewer): void
    {
        $this->sections[$previewer->section()] = $previewer;
    }

    /** Preview a link, or null to leave it plain. */
    public function for(Workspace $workspace, string $url): ?LinkPreview
    {
        $host = parse_url(config()->string('app.frontend_url'), PHP_URL_HOST);
        [$workspaceId, $section, $id] = array_pad(explode('/', trim((string) parse_url($url, PHP_URL_PATH), '/')), 3, '');

        return parse_url($url, PHP_URL_HOST) === $host && $workspaceId === $workspace->id && Str::isUuid($id) ? ($this->sections[$section] ?? null)?->preview($workspace, $id) : null;
    }
}
