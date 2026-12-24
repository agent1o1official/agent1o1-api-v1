<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Artifacts;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Models\Artifacts\Artifact;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Download a version of a piece of work. */
final class ArtifactDownloadController extends Controller
{
    /** Download it. */
    public function show(Workspace $workspace, Artifact $artifact, #[CurrentUser] User $user): StreamedResponse
    {
        Gate::authorize('perform', [$workspace, Permission::ArtifactView]);
        abort_if($artifact->workspace_id !== $workspace->id || ! $artifact->isAccessibleBy($user, Gate::allows('perform', [$workspace, Permission::ArtifactManage])), 404);

        return Storage::disk($artifact->disk)->download($artifact->path, $artifact->filename, ['Content-Type' => $artifact->mime_type, 'X-Content-Type-Options' => 'nosniff']);
    }
}
