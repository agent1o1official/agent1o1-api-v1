<?php

declare(strict_types=1);

namespace App\Ai\Tools\Orb;

use App\Models\Runtime\Session;
use App\Models\Skills\Skill;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Load a skill's instructions, from the workspace's shared skills or the member's own. */
final readonly class UseSkillTool implements Tool
{
    public const string NAME = 'use_skill';

    public function __construct(private Session $session) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Loads the full instructions of one of the skills listed in your instructions, by its slug, so you can follow them for the task at hand.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $skill = self::visible($this->session)->where('slug', $request->string('slug')->toString())->first();

        return $skill instanceof Skill ? "Skill \"{$skill->name}\":\n{$skill->instructions}" : 'No such skill.';
    }

    /**
     * Get the skills a session's member may use: the workspace's shared ones and their own.
     *
     * @return Builder<Skill>
     */
    public static function visible(Session $session): Builder
    {
        return Skill::query()
            ->where('workspace_id', $session->workspace_id)
            ->where(fn (Builder $query): Builder => $query->where('is_shared', true)->orWhere('created_by', $session->user_id));
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['slug' => $schema->string()->required()];
    }
}
