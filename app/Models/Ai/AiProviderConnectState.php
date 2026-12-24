<?php

declare(strict_types=1);

namespace App\Models\Ai;

use App\Enums\Integrations\ConnectorCredentialScope;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A one-click provider connection someone started, waiting for the provider to send them back; only the state's hash is kept.
 *
 * @property ConnectorCredentialScope $scope
 * @property CarbonImmutable $expires_at
 * @property-read Workspace $workspace
 */
#[Fillable(['workspace_id', 'user_id', 'execution_provider', 'scope', 'state_hash', 'code_verifier', 'redirect_uri', 'expires_at'])]
#[Hidden(['code_verifier'])]
class AiProviderConnectState extends Model
{
    use HasUuids;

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
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scope' => ConnectorCredentialScope::class,
            'code_verifier' => 'encrypted',
            'expires_at' => 'datetime',
        ];
    }
}
