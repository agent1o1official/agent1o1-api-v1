<?php

declare(strict_types=1);

namespace App\Models\Integrations;

use App\Enums\Integrations\ConnectorCredentialScope;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Override;

/**
 * An account a workspace connected to an app, with its tokens or keys, stored encrypted.
 *
 * A personal account is only visible to, and used for, the person who connected it.
 *
 * @property ConnectorCredentialScope $scope
 * @property array<string, mixed> $data
 * @property ?CarbonImmutable $expires_at
 * @property ?CarbonImmutable $last_used_at
 * @property-read Connector $connector
 * @property-read Workspace $workspace
 */
#[Fillable(['workspace_id', 'connector_id', 'created_by', 'name', 'scope', 'is_default', 'data', 'account_label', 'expires_at'])]
#[Hidden(['data'])]
class ConnectorCredential extends Model
{
    use HasUuids, SoftDeletes;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'scope' => 'team',
        'is_default' => false,
        'account_label' => null,
        'expires_at' => null,
        'last_used_at' => null,
        'last_tested_at' => null,
        'last_test_ok' => null,
        'last_test_message' => null,
    ];

    /**
     * Get the app.
     *
     * @return BelongsTo<Connector, $this>
     */
    public function connector(): BelongsTo
    {
        return $this->belongsTo(Connector::class);
    }

    /**
     * Get the workspace.
     *
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** Determine whether the account's access has run out. */
    public function isExpired(): bool
    {
        return $this->expires_at?->isPast() ?? false;
    }

    /** Determine whether its access can be renewed without the person reconnecting. */
    public function canRefresh(): bool
    {
        return is_string($this->data['refresh_token'] ?? null)
            && ! isset($this->data['refresh_rejected_at'])
            && $this->connector->isOAuth();
    }

    /** Determine whether a user of a workspace can see and use it: it is the workspace's, and the team's or their own. */
    public function isVisibleTo(Workspace $workspace, User $user): bool
    {
        return $this->workspace_id === $workspace->id
            && ($this->scope === ConnectorCredentialScope::Team || $this->created_by === $user->id);
    }

    /** Make it the account used for its app when a step names none, among accounts of the same scope. */
    public function markAsDefault(): void
    {
        DB::transaction(function (): void {
            self::query()
                ->where('workspace_id', $this->workspace_id)
                ->where('connector_id', $this->connector_id)
                ->where('scope', $this->scope)
                ->when($this->scope === ConnectorCredentialScope::Personal, fn (Builder $query): Builder => $query->where('created_by', $this->created_by))
                ->update(['is_default' => false]);

            $this->forceFill(['is_default' => true])->save();
        });
    }

    /**
     * Keep only accounts a user can see: the team's, and their own personal ones.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        $query->where(fn (Builder $query): Builder => $query->where('scope', ConnectorCredentialScope::Team)
            ->orWhere(fn (Builder $query): Builder => $query->where('scope', ConnectorCredentialScope::Personal)->where('created_by', $user->id)));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scope' => ConnectorCredentialScope::class,
            'is_default' => 'boolean',
            'data' => 'encrypted:array',
            'expires_at' => 'datetime',
            'last_used_at' => 'datetime',
            'last_tested_at' => 'datetime',
            'last_test_ok' => 'boolean',
        ];
    }
}
