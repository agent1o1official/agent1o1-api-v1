<?php

declare(strict_types=1);

namespace App\Models\Runtime;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The cloud computer a session runs code on, kept while it is in use.
 *
 * @property ?string $access_token
 * @property int $seconds_used
 * @property ?CarbonImmutable $last_used_at
 * @property-read Session $session
 */
#[Fillable(['workspace_id', 'session_id', 'provider', 'provider_sandbox_id', 'access_token', 'seconds_used', 'last_used_at'])]
#[Hidden(['access_token'])]
#[Table(name: 'runtime_sandboxes')]
class Sandbox extends Model
{
    use HasUuids;

    /**
     * Get the session.
     *
     * @return BelongsTo<Session, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(Session::class, 'session_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'seconds_used' => 'integer',
            'last_used_at' => 'datetime',
        ];
    }
}
