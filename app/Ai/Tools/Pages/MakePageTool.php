<?php

declare(strict_types=1);

namespace App\Ai\Tools\Pages;

use App\Actions\Pages\CreatePage;
use App\Contracts\Runtime\ActsWithEffect;
use App\Data\Runtime\ActionPreview;
use App\Enums\Integrations\ActionEffect;
use App\Exceptions\ApiException;
use App\Models\Auth\User;
use App\Models\Runtime\Session;
use App\Models\Workflows\Workflow;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Make a page for a published Playbook, with a field for each input, a Run button and its outputs; it stays a draft until published. */
final readonly class MakePageTool implements ActsWithEffect, Tool
{
    public const string NAME = 'make_page';

    /** Create a new tool instance. */
    public function __construct(private Session $session) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Makes a page (a form people fill in to run a Playbook) for a Playbook id from list_playbooks. It starts as a draft only members see; publish it with publish_page.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $workflow = $this->workflow($request->string('playbook_id')->toString());
        $user = $this->session->loadMissing('user')->user;

        if (! $workflow instanceof Workflow || ! $user instanceof User) {
            return 'No such Playbook. Use list_playbooks to find its id.';
        }

        $name = $request->string('name')->trim()->toString();

        try {
            $page = resolve(CreatePage::class)->handle($workflow, $user, $name === '' ? null : $name);
        } catch (ApiException $e) {
            return "Couldn't make it: {$e->getMessage()}";
        }

        return "Made the page \"{$page->name}\" (id {$page->id}) as a draft. Publish it with publish_page.";
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'playbook_id' => $schema->string()->required(),
            'name' => $schema->string()->description('The page\'s name; the Playbook\'s by default.'),
        ];
    }

    /**
     * Making a draft page changes the workspace.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function effect(array $arguments): ActionEffect
    {
        return ActionEffect::Write;
    }

    /**
     * Name the page and its Playbook for the member.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function preview(array $arguments): ActionPreview
    {
        $workflow = $this->workflow(Cast::string($arguments['playbook_id'] ?? ''));

        return new ActionPreview(title: 'Make a page for the Playbook "'.($workflow->name ?? 'unknown').'"', summary: filled($arguments['name'] ?? null) ? 'Named "'.Cast::string($arguments['name']).'"' : null);
    }

    /** Find a published Playbook in the member's workspace. */
    private function workflow(string $id): ?Workflow
    {
        return Str::isUuid($id) ? Workflow::query()->where('workspace_id', $this->session->workspace_id)->visible()->whereNotNull('current_version_id')->find($id) : null;
    }
}
