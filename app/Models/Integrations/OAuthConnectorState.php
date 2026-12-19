<?php

declare(strict_types=1);

namespace App\Models\Integrations;

use App\Enums\Integrations\ConnectorCredentialScope;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An OAuth connection someone started, waiting for the app to send them back; only the state's hash is kept.
 *
 * @property ConnectorCredentialScope $scope
 * @property CarbonImmutable $expires_at
 * @property-read Connector $connector
 * @property-read Workspace $workspace
 */
#[Fillable(['workspace_id', 'user_id', 'connector_id', 'connector_credential_id', 'state_hash', 'name', 'scope', 'redirect_uri', 'expires_at'])]
#[Table(name: 'oauth_connector_states')]
class OAuthConnectorState extends Model
{
    use HasUuids;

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

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scope' => ConnectorCredentialScope::class,
            'expires_at' => 'datetime',
        ];
    }
}
