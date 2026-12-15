<?php

declare(strict_types=1);

namespace App\Services\Artifacts;

use App\Enums\Workspaces\Permission;
use App\Models\Artifacts\Artifact;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Rules\Artifacts\MessageFiles;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

/** Get the files a chat message carries, by id, keeping the new ones; a file the member can't open is refused. */
final readonly class CollectMessageFiles
{
    public function __construct(private StoreMessageFiles $store) {}

    /**
     * Get them.
     *
     * @return list<string>
     *
     * @throws ValidationException
     */
    public function handle(FormRequest $request, Workspace $workspace, User $user): array
    {
        $ids = Cast::strings($request->input('attachments') ?? []);
        $canManage = $workspace->roleOf($user)?->has(Permission::ArtifactManage) ?? false;

        if ($ids !== [] && Artifact::query()->whereKey($ids)->where('workspace_id', $workspace->id)->accessibleBy($user, $canManage)->count() !== count($ids)) {
            throw ValidationException::withMessages(['attachments' => 'One of those files isn\'t there or isn\'t yours to open.']);
        }

        return [...$ids, ...$this->store->handle($workspace, $user, MessageFiles::uploaded($request))];
    }
}
