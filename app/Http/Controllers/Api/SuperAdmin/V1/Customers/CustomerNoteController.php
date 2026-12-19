<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Customers;

use App\Enums\Admin\SuperAdminAbility;
use App\Exceptions\Admin\AdminRefused;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\CustomerNoteRequest;
use App\Http\Resources\Admin\CustomerNoteResource;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\SuperAdminAccountNote;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Admin\Customers\CustomerAnnotations;
use App\Services\Admin\Customers\CustomerSubjects;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** List, add and delete notes on a customer. */
final readonly class CustomerNoteController
{
    public function __construct(private CustomerAnnotations $annotations) {}

    /** List them, with the tags. */
    public function index(AdminRequest $request, string $type, string $id): JsonResponse
    {
        $subject = $this->subject($request, $type, $id);

        return ApiResponse::success(['notes' => CustomerNoteResource::collection($this->annotations->notes($subject))->resolve($request), 'tags' => $this->annotations->tags($subject)]);
    }

    /**
     * Add one.
     *
     * @throws AdminRefused
     */
    public function store(CustomerNoteRequest $request, string $type, string $id): JsonResponse
    {
        $this->assertCanAnnotate($request);

        return ApiResponse::created(CustomerNoteResource::make($this->annotations->addNote($request->admin(), $this->subject($request, $type, $id), $request->string('body')->toString()))->resolve($request));
    }

    /**
     * Delete one.
     *
     * @throws AdminRefused
     */
    public function destroy(AdminRequest $request, string $type, string $id, string $note): Response
    {
        $this->assertCanAnnotate($request);
        $subject = $this->subject($request, $type, $id);
        $this->annotations->deleteNote($request->admin(), $subject, SuperAdminAccountNote::query()->where('subject_type', $type)->where('subject_id', $subject->id)->findOrFail($note));

        return ApiResponse::noContent();
    }

    /**
     * Refuse a super admin who may not write notes.
     *
     * @throws AdminRefused
     */
    private function assertCanAnnotate(AdminRequest $request): void
    {
        if (! $request->admin()->hasAbility(SuperAdminAbility::CustomersAnnotate)) {
            throw new AdminRefused('This action is unauthorized.');
        }
    }

    /**
     * Find the record a route names, refusing a kind the super admin may not see.
     *
     * @throws AdminRefused
     */
    private function subject(AdminRequest $request, string $type, string $id): User|Workspace
    {
        if (! $request->admin()->hasAbility(CustomerSubjects::viewAbility($type))) {
            throw new AdminRefused('This action is unauthorized.');
        }

        return $type === CustomerSubjects::USER ? User::query()->findOrFail($id) : Workspace::query()->findOrFail($id);
    }
}
