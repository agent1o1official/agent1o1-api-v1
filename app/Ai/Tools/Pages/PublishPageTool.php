<?php

declare(strict_types=1);

namespace App\Ai\Tools\Pages;

use App\Actions\Pages\PublishPage;
use App\Actions\Pages\UpdatePage;
use App\Contracts\Runtime\ActsWithEffect;
use App\Data\Runtime\ActionPreview;
use App\Enums\Integrations\ActionEffect;
use App\Enums\Pages\PageAccess;
use App\Exceptions\ApiException;
use App\Exceptions\Pages\PageChangeRefused;
use App\Models\Auth\User;
use App\Models\Pages\Page;
use App\Models\Runtime\Session;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Publish a page's draft, for workspace members or for anyone with its link. */
final readonly class PublishPageTool implements ActsWithEffect, Tool
{
    public const string NAME = 'publish_page';

    private const string LINK = 'link';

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
        return 'Publishes a page by its id from list_pages or make_page. share "workspace" (the default) lets members use it; "link" lets anyone with the link run its Playbook, so only use it when the member asked to share it outside.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $page = $this->page($request->string('page_id')->toString());
        $user = $this->session->loadMissing('user')->user;

        if (! $page instanceof Page || ! $user instanceof User) {
            return 'No such page. Use list_pages to find its id.';
        }

        try {
            // Together, so a publish that is refused can't leave an older live version open to anyone with the link.
            $page = DB::transaction(function () use ($page, $request, $user): Page {
                if ($this->sharesOutside($request->all()) && ! $page->access->isPublic()) {
                    resolve(UpdatePage::class)->handle($page, ['access' => PageAccess::Link->value]);
                }

                return resolve(PublishPage::class)->handle($page->load('workflow'), $user);
            });
        } catch (PageChangeRefused $e) {
            return "Couldn't publish it: {$e->getMessage()} ".implode(' ', $e->problems);
        } catch (ApiException $e) {
            return "Couldn't publish it: {$e->getMessage()}";
        }

        return $page->access->isPublic()
            ? "Published \"{$page->name}\". Anyone with the link can use it: {$page->publicUrl()}"
            : "Published \"{$page->name}\" for workspace members.";
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'page_id' => $schema->string()->required(),
            'share' => $schema->string()->enum(['workspace', self::LINK])->description('Who can use it: workspace members (the default), or anyone with the link.'),
        ];
    }

    /**
     * Sharing a page outside lets strangers run its Playbook; publishing for members only changes the workspace.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function effect(array $arguments): ActionEffect
    {
        $page = $this->page(Cast::string($arguments['page_id'] ?? ''));

        return $this->sharesOutside($arguments) || ($page?->access->isPublic() ?? false) ? ActionEffect::External : ActionEffect::Write;
    }

    /**
     * Name the page and who will be able to use it.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function preview(array $arguments): ActionPreview
    {
        $page = $this->page(Cast::string($arguments['page_id'] ?? ''));
        $public = $this->sharesOutside($arguments) || ($page?->access->isPublic() ?? false);

        return new ActionPreview(
            title: 'Publish the page "'.($page->name ?? 'unknown').'"',
            summary: $public ? 'Anyone with its link will be able to run the Playbook "'.($page?->workflow->name ?? 'unknown').'".' : 'Workspace members will be able to use it.',
            destination: $public && $page instanceof Page ? $page->publicUrl() : null,
        );
    }

    /**
     * Determine whether the call shares the page outside the workspace.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function sharesOutside(array $arguments): bool
    {
        return ($arguments['share'] ?? null) === self::LINK;
    }

    /** Find a page in the member's workspace. */
    private function page(string $id): ?Page
    {
        return Page::query()->with('workflow')->where('workspace_id', $this->session->workspace_id)->find($id);
    }
}
