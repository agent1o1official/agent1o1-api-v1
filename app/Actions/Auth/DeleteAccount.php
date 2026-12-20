<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Actions\Workspaces\DeleteWorkspace;
use App\Enums\Auth\AuthEvent;
use App\Exceptions\Auth\AccountDeletionBlocked;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Auth\AccountDeletion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Delete a user's account, unless it owns workspaces that others use or that will be charged again. */
final readonly class DeleteAccount
{
    public function __construct(
        private RevokeTokens $revokeTokens,
        private RecordAuthEvent $recordAuthEvent,
        private AccountDeletion $deletion,
        private DeleteWorkspace $deleteWorkspace,
    ) {}

    /**
     * Delete it with the workspaces it owns alone; revoke every token first, as a live refresh token could otherwise mint new ones.
     *
     * @throws AccountDeletionBlocked while it owns workspaces others use or that will be charged again
     */
    public function handle(User $user): void
    {
        $blockers = $this->deletion->blockers($user);

        if ($blockers !== []) {
            throw new AccountDeletionBlocked($blockers);
        }

        $this->revokeTokens->handle($user);

        $this->recordAuthEvent->handle(AuthEvent::AccountDeleted, $user);

        $avatar = $user->avatarPath();
        $exports = "data-exports/{$user->id}";

        DB::transaction(function () use ($user): void {
            foreach (Workspace::query()->where('owner_id', $user->id)->get() as $workspace) {
                $this->deleteWorkspace->handle($workspace);
            }

            $user->delete();
        });

        Storage::deleteDirectory($exports);

        if (is_string($avatar)) {
            Storage::delete($avatar);
        }
    }
}
