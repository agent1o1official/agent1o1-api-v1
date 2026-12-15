<?php

declare(strict_types=1);

namespace App\Services\Artifacts;

use App\Actions\Artifacts\StoreArtifact;
use App\Enums\Artifacts\ArtifactOrigin;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\UploadedFile;

/** Keep the files a member sends with a chat message; chatting is enough, managing the workspace's work isn't needed. */
final readonly class StoreMessageFiles
{
    public function __construct(private StoreArtifact $store) {}

    /**
     * Keep them, getting their ids.
     *
     * @param  list<UploadedFile>  $files
     *
     * @return list<string>
     */
    public function handle(Workspace $workspace, User $user, array $files): array
    {
        return array_map(fn (UploadedFile $file): string => $this->store->handle($workspace, $file->getClientOriginalName(), $file->getMimeType() ?? 'application/octet-stream', $file, ArtifactOrigin::Uploaded, $user, metadata: ['sent_in_chat' => true])->id, $files);
    }
}
