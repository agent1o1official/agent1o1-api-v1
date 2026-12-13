<?php

declare(strict_types=1);

namespace App\Actions\Orb;

use App\Ai\Tools\Orb\AddRuleTool;
use App\Enums\Orb\ActionCategory;
use App\Exceptions\Orb\RuleRefused;
use App\Models\Auth\User;
use App\Models\Orb\Rule;
use App\Models\Workspaces\Workspace;
use App\Services\Orb\Decisions\ActionClassifier;

/** Save something a member lets Orb do without asking, refusing what rules never cover. */
final readonly class CreateRule
{
    public function __construct(private ActionClassifier $classifier) {}

    /**
     * Save it.
     *
     * @param  list<string>  $recipients
     *
     * @throws RuleRefused
     */
    public function handle(User $user, Workspace $workspace, string $tool, string $description, ?string $destination = null, array $recipients = []): Rule
    {
        if ($tool === AddRuleTool::NAME) {
            throw new RuleRefused('Adding rules always needs your decision.');
        }

        $categories = $this->classifier->categories($tool);

        if ($categories !== []) {
            throw new RuleRefused('Rules never cover '.implode(' or ', array_map(fn (ActionCategory $category): string => $category->label(), $categories)).'.');
        }

        return Rule::query()->create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'tool' => $tool,
            'destination' => $destination === null || trim($destination) === '' ? null : trim($destination),
            'recipients' => $recipients === [] ? null : array_map(trim(...), $recipients),
            'description' => $description,
        ]);
    }
}
