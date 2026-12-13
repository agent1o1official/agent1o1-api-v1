<?php

declare(strict_types=1);

namespace App\Ai\Tools\Runtime;

use App\Models\Runtime\Session;
use App\Models\Skills\Skill;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Load a skill's instructions: for a member, the workspace's shared skills or their own; for an agent, only the skills it was given. */
final readonly class UseSkillTool implements Tool
{
    public const string NAME = 'use_skill';

    /**
     * @param  ?list<string>  $skillIds  null for every skill the member may use
     */
    public function __construct(
        private Session $session,
        private ?array $skillIds = null,
    ) {}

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
        $skill = self::visible($this->session, $this->skillIds)->where('slug', $request->string('slug')->toString())->first();

        return $skill instanceof Skill ? "Skill \"{$skill->name}\":\n{$skill->instructions}" : 'No such skill.';
    }

    /**
     * Get the skills a session may use: the ones given, else the workspace's shared ones and the member's own.
     *
     * @param  ?list<string>  $skillIds
     *
     * @return Builder<Skill>
     */
    public static function visible(Session $session, ?array $skillIds = null): Builder
    {
        return Skill::query()
            ->where('workspace_id', $session->workspace_id)
            ->when($skillIds !== null, fn (Builder $query): Builder => $query->whereKey($skillIds ?? []))
            ->when($skillIds === null, fn (Builder $query): Builder => $query->where(fn (Builder $query): Builder => $query->where('is_shared', true)->orWhere('created_by', $session->user_id)));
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
