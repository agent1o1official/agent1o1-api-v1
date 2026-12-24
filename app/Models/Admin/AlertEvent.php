<?php

declare(strict_types=1);

namespace App\Models\Admin;

use App\Enums\Admin\AlertSeverity;
use App\Enums\Admin\AlertStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One problem a rule found, kept open while it lasts and resolved when it stops.
 *
 * @property AlertSeverity $severity
 * @property AlertStatus $status
 * @property ?array<string, mixed> $context
 * @property CarbonImmutable $first_fired_at
 * @property CarbonImmutable $last_fired_at
 * @property ?CarbonImmutable $last_notified_at
 * @property ?CarbonImmutable $escalated_at
 * @property int $occurrences
 * @property-read ?AlertRule $rule
 */
#[Fillable(['alert_rule_id', 'fingerprint', 'severity', 'status', 'title', 'context', 'first_fired_at', 'last_fired_at', 'last_notified_at', 'escalated_at', 'occurrences', 'acknowledged_by', 'acknowledged_at', 'resolved_at'])]
class AlertEvent extends Model
{
    use HasUuids;

    /**
     * Get its rule.
     *
     * @return BelongsTo<AlertRule, $this>
     */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(AlertRule::class, 'alert_rule_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['severity' => AlertSeverity::class, 'status' => AlertStatus::class, 'context' => 'array', 'first_fired_at' => 'datetime', 'last_fired_at' => 'datetime', 'last_notified_at' => 'datetime', 'escalated_at' => 'datetime', 'occurrences' => 'integer', 'acknowledged_at' => 'datetime', 'resolved_at' => 'datetime'];
    }
}
