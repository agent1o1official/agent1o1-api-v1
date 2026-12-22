<?php

declare(strict_types=1);

namespace App\Ai\Tools\Runtime;

use App\Contracts\Runtime\ActsWithEffect;
use App\Data\Runtime\ActionPreview;
use App\Enums\Integrations\ActionEffect;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Skills\Sources\SkillSources;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Bring skills from a GitHub repository into the workspace, kept in sync with it. */
final readonly class ImportSkillsTool implements ActsWithEffect, Tool
{
    public const string NAME = 'import_skills';

    public function __construct(private Workspace $workspace, private User $user) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Connects a GitHub repository of skills to the workspace and keeps them in sync. Give the repository as owner/name, and the folder when the skills aren\'t at its root. Only public repositories work here; a private one is connected in Skills with a GitHub account.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        try {
            $source = resolve(SkillSources::class)->create($this->workspace, $this->user, array_filter(['repo' => $request->string('repo')->toString(), 'path' => $request->string('path')->toString()], filled(...)));
        } catch (ValidationException $exception) {
            return Cast::string(collect($exception->errors())->flatten()->first()) ?: 'That repository can\'t be used.';
        }

        return "Connected {$source->repo}. Its skills appear in Skills in a moment.";
    }

    /**
     * It brings in instructions from outside, so a person looks first.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function effect(array $arguments): ActionEffect
    {
        return ActionEffect::External;
    }

    /**
     * Show what would change.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function preview(array $arguments): ActionPreview
    {
        return new ActionPreview(title: 'Import skills from '.Cast::string($arguments['repo'] ?? ''), summary: Cast::string($arguments['path'] ?? '') ?: null);
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['repo' => $schema->string()->required(), 'path' => $schema->string()];
    }
}
