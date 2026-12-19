<?php

declare(strict_types=1);

namespace App\Models\Admin;

use App\Enums\Admin\AlertSeverity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One thing the platform watches for, such as a failed-runs spike, with its thresholds, loudness and cooldown.
 *
 * @property array<string, mixed> $config
 * @property AlertSeverity $severity
 * @property int $cooldown_minutes
 * @property bool $enabled
 * @property ?CarbonImmutable $snoozed_until
 */
#[Fillable(['key', 'name', 'type', 'config', 'severity', 'cooldown_minutes', 'enabled', 'snoozed_until'])]
class AlertRule extends Model
{
    use HasUuids;

    /** Read one threshold, falling back to the given default. */
    public function setting(string $key, mixed $default = null): mixed
    {
        return $this->config[$key] ?? $default;
    }

    /** Determine whether its notifications are snoozed. */
    public function isSnoozed(): bool
    {
        return $this->snoozed_until !== null && $this->snoozed_until->isFuture();
    }

    /**
     * Get its events.
     *
     * @return HasMany<AlertEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(AlertEvent::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['config' => 'array', 'severity' => AlertSeverity::class, 'cooldown_minutes' => 'integer', 'enabled' => 'boolean', 'snoozed_until' => 'datetime'];
    }
}
