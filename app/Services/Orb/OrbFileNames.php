<?php

declare(strict_types=1);

namespace App\Services\Orb;

use App\Ai\Tools\Orb\SaveWorkTool;
use App\Ai\Tools\Runtime\CreateFileTool;
use App\Enums\Artifacts\ArtifactOrigin;
use App\Models\Artifacts\Artifact;
use App\Models\Auth\User;

/**
 * Name a file the way Orb is told of it, with how to save its next version when Orb made it for the member.
 */
final readonly class OrbFileNames
{
    /**
     * Get the file's name as Orb is told of it.
     */
    public function for(Artifact $file, User $member): string
    {
        $tool = $this->changeTool($file, $member);

        return $tool === null ? $file->title : "{$file->title} ({$file->filename}, id {$file->id}; to change it, use {$tool} with this id as replaces)";
    }

    /**
     * Get the tool that saves the file's next version, if Orb made it for the member.
     */
    private function changeTool(Artifact $file, User $member): ?string
    {
        return match (true) {
            $file->origin !== ArtifactOrigin::Made || $file->created_by !== $member->id || ($file->metadata['made_by'] ?? null) !== OrbHost::KEY => null,
            array_key_exists('thread_id', $file->metadata) => SaveWorkTool::NAME,
            in_array(mb_strtolower(pathinfo($file->filename, PATHINFO_EXTENSION)), CreateFileTool::extensions(), true) => CreateFileTool::NAME,
            default => null,
        };
    }
}
