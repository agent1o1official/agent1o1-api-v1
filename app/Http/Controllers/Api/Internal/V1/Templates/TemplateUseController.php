<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Templates;

use App\Actions\Templates\UseTemplate;
use App\Enums\Workflows\FolderType;
use App\Enums\Workspaces\Permission;
use App\Exceptions\Templates\TemplateNotUsable;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Templates\Template;
use App\Models\Workspaces\Workspace;
use App\Rules\Workflows\WorkspaceFolder;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Make a Playbook, agent or page from a template. */
final class TemplateUseController extends Controller
{
    /**
     * Use it.
     *
     * @throws TemplateNotUsable
     */
    public function store(Request $request, Workspace $workspace, Template $template, #[CurrentUser] User $user, UseTemplate $use): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::TemplateView]);
        Gate::authorize('perform', [$workspace, $template->type->createPermission()]);
        abort_unless($template->isVisibleTo($workspace), 404);
        $request->validate(['name' => ['nullable', 'string', 'max:120'], 'folder_id' => ['nullable', 'uuid', WorkspaceFolder::of($workspace, FolderType::Workflow)], 'workflow_id' => ['nullable', 'uuid']]);

        $made = $use->handle($template, $workspace, $user, [
            'name' => $request->filled('name') ? $request->string('name')->toString() : null,
            'folder_id' => $request->filled('folder_id') ? $request->string('folder_id')->toString() : null,
            'workflow_id' => $request->filled('workflow_id') ? $request->string('workflow_id')->toString() : null,
        ]);

        return ApiResponse::created(['made' => ['type' => $template->type->value, 'id' => Cast::string($made->getKey()), 'name' => $made->name]], 'Made from the template.');
    }
}
