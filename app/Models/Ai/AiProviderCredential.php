<?php

declare(strict_types=1);

namespace App\Models\Ai;

use App\Enums\Ai\AiProviderAuthMethod;
use App\Enums\Ai\AiProviderCredentialStatus;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Routing\SeatContextRepository;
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
 * A workspace's own key for an AI provider, so its calls run on its account instead of the platform's credits.
 *
 * A team key serves everyone; a personal key only the person who added it.
 * The key is stored encrypted; only a short hint of it is ever shown.
 *
 * @property ConnectorCredentialScope $scope
 * @property array<string, mixed> $data
 * @property AiProviderAuthMethod $auth_method
 * @property AiProviderCredentialStatus $validation_status
 * @property ?CarbonImmutable $token_expires_at
 * @property ?CarbonImmutable $last_validated_at
 * @property ?CarbonImmutable $last_used_at
 * @property-read Workspace $workspace
 * @property-read ?User $creator
 */
#[Fillable(['workspace_id', 'created_by', 'execution_provider', 'scope', 'is_default', 'name', 'data', 'auth_method', 'token_expires_at', 'key_hint', 'validation_status', 'validation_message', 'last_validated_at'])]
#[Hidden(['data'])]
class AiProviderCredential extends Model
{
    use HasUuids, SoftDeletes;

    /** Forget the workspace's cached routing whenever it changes. */
    #[Override]
    protected static function booted(): void
    {
        static::saved(function (self $credential): void {
            SeatContextRepository::bump($credential->workspace_id);
        });
        static::deleted(function (self $credential): void {
            SeatContextRepository::bump($credential->workspace_id);
        });
    }

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'scope' => 'team',
        'is_default' => false,
        'name' => null,
        'auth_method' => 'api_key',
        'token_expires_at' => null,
        'key_hint' => null,
        'validation_status' => 'unvalidated',
        'validation_message' => null,
        'last_validated_at' => null,
        'last_used_at' => null,
    ];

    /** Get a short, safe hint of a key: its first and last characters. */
    public static function hintFor(string $apiKey): string
    {
        return strlen($apiKey) <= 12 ? '…'.substr($apiKey, -4) : substr($apiKey, 0, 4).'…'.substr($apiKey, -4);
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

    /**
     * Get who added it.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Get the key, or the access token of a one-click connection. */
    public function apiKey(): string
    {
        $key = $this->data['api_key'] ?? null;

        return is_string($key) ? $key : '';
    }

    /** Get the refresh token of a one-click connection. */
    public function refreshToken(): ?string
    {
        $token = $this->data['refresh_token'] ?? null;

        return is_string($token) && $token !== '' ? $token : null;
    }

    /** Determine whether it is a one-click connection that renews itself. */
    public function isOAuth(): bool
    {
        return $this->auth_method === AiProviderAuthMethod::OAuth;
    }

    /** Determine whether its token runs out within the given seconds. */
    public function tokenExpiresWithin(int $seconds): bool
    {
        return $this->isOAuth() && $this->token_expires_at !== null && $this->token_expires_at->lte(now()->addSeconds($seconds));
    }

    /** Determine whether it worked when last checked. */
    public function isValid(): bool
    {
        return $this->validation_status === AiProviderCredentialStatus::Valid;
    }

    /** Determine whether a member of the workspace can see and use it: the team's, or their own. */
    public function isVisibleTo(Workspace $workspace, User $user): bool
    {
        return $this->workspace_id === $workspace->id
            && ($this->scope === ConnectorCredentialScope::Team || $this->created_by === $user->id);
    }

    /** Make it the key used for its provider, among keys of the same scope. */
    public function markAsDefault(): void
    {
        DB::transaction(function (): void {
            $this->siblings()->update(['is_default' => false]);
            $this->forceFill(['is_default' => true])->save();
        });
    }

    /** Determine whether another key of its provider and scope is the default. */
    public function groupHasDefault(): bool
    {
        return $this->siblings()->whereKeyNot($this->getKey())->where('is_default', true)->exists();
    }

    /**
     * Get the keys of the same provider and scope; for a personal key, the same person's.
     *
     * @return Builder<self>
     */
    public function siblings(): Builder
    {
        return self::query()
            ->where('workspace_id', $this->workspace_id)
            ->where('execution_provider', $this->execution_provider)
            ->where('scope', $this->scope)
            ->when($this->scope === ConnectorCredentialScope::Personal, fn (Builder $query): Builder => $query->where('created_by', $this->created_by));
    }

    /**
     * Keep only keys a user can see: the team's, and their own personal ones.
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
            'auth_method' => AiProviderAuthMethod::class,
            'token_expires_at' => 'datetime',
            'validation_status' => AiProviderCredentialStatus::class,
            'last_validated_at' => 'datetime',
            'last_used_at' => 'datetime',
        ];
    }
}
