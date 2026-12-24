<?php

declare(strict_types=1);

namespace App\Contracts\Channels;

use App\Data\Channels\LinkPreview;
use App\Models\Workspaces\Workspace;

/** An area whose pages can be previewed when their link is shared; it registers itself with LinkPreviews. */
interface PreviewsLinks
{
    /** Get the part of the path its pages live under, such as "workflows". */
    public function section(): string;

    /** Preview the page with this id in the workspace, or null when there is none. */
    public function preview(Workspace $workspace, string $id): ?LinkPreview;
}
