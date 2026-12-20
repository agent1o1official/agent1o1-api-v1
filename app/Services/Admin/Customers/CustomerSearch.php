<?php

declare(strict_types=1);

namespace App\Services\Admin\Customers;

use App\Enums\Admin\SuperAdminAbility;
use App\Models\Admin\SuperAdmin;
use App\Models\Auth\User;
use App\Models\Runs\Run;
use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** One search box for users, workspaces and runs: each kind is searched only when the super admin may see it, and the kinds left out are named. */
final readonly class CustomerSearch
{
    public const int MIN_LENGTH = 2;

    public const int LIMIT = 8;

    public function __construct(private CustomerAnnotations $annotations) {}

    /**
     * Search.
     *
     * @return array{users: list<array<string, mixed>>, workspaces: list<array<string, mixed>>, runs: list<array<string, mixed>>, skipped: list<string>}
     */
    public function search(SuperAdmin $admin, string $term): array
    {
        $term = str_replace(['%', '\\', '_'], '', trim($term));
        $result = ['users' => [], 'workspaces' => [], 'runs' => [], 'skipped' => []];

        if (mb_strlen($term) < self::MIN_LENGTH) {
            return $result;
        }

        foreach (['users' => SuperAdminAbility::UsersView, 'workspaces' => SuperAdminAbility::WorkspacesView, 'runs' => SuperAdminAbility::RunsView] as $kind => $ability) {
            if (! $admin->hasAbility($ability)) {
                $result['skipped'][] = $kind;

                continue;
            }

            $result[$kind] = match ($kind) {
                'users' => $this->users($term),
                'workspaces' => $this->workspaces($term),
                'runs' => $this->runs($term),
            };
        }

        return $result;
    }

    /**
     * Find users by email, name or id.
     *
     * @return list<array<string, mixed>>
     */
    private function users(string $term): array
    {
        $users = User::query()
            ->where(fn (Builder $query): Builder => $query->whereLike('email', '%'.addcslashes($term, '\\%_').'%')->orWhereLike('name', '%'.addcslashes($term, '\\%_').'%')->when(Str::isUuid($term), fn (Builder $inner): Builder => $inner->orWhere('id', $term)))
            ->orderBy('email')->limit(self::LIMIT)->get();
        $tags = $this->annotations->tagsFor(CustomerSubjects::USER, $users->modelKeys());

        return array_values($users->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'suspended_at' => $user->suspended_at, 'email_verified_at' => $user->email_verified_at, 'tags' => $tags[$user->id] ?? []])->all());
    }

    /**
     * Find workspaces by name, slug or id.
     *
     * @return list<array<string, mixed>>
     */
    private function workspaces(string $term): array
    {
        $workspaces = Workspace::query()->with('owner')
            ->where(fn (Builder $query): Builder => $query->whereLike('name', '%'.addcslashes($term, '\\%_').'%')->orWhereLike('slug', '%'.addcslashes($term, '\\%_').'%')->when(Str::isUuid($term), fn (Builder $inner): Builder => $inner->orWhere('id', $term)))
            ->orderBy('name')->limit(self::LIMIT)->get();
        $tags = $this->annotations->tagsFor(CustomerSubjects::WORKSPACE, $workspaces->modelKeys());

        return array_values($workspaces->map(fn (Workspace $workspace): array => ['id' => $workspace->id, 'name' => $workspace->name, 'slug' => $workspace->slug, 'owner_email' => $workspace->owner?->email, 'suspended_at' => $workspace->suspended_at, 'tags' => $tags[$workspace->id] ?? []])->all());
    }

    /**
     * Find runs by id, whole or by its first eight or more characters.
     *
     * @return list<array<string, mixed>>
     */
    private function runs(string $term): array
    {
        if (preg_match('/^[0-9a-f-]{8,36}$/i', $term) !== 1) {
            return [];
        }

        return array_values(Run::query()->with('workspace')->whereLike('id', Str::lower($term).'%')->latest()->limit(self::LIMIT)->get()
            ->map(fn (Run $run): array => ['id' => $run->id, 'status' => $run->status->value, 'workspace' => ['id' => $run->workspace->id, 'name' => $run->workspace->name], 'created_at' => $run->created_at])->all());
    }
}
