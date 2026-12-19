<?php

declare(strict_types=1);

namespace App\Models\Channels;

use App\Enums\Channels\SlackStepStatus;
use App\Models\Runs\Run;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A custom step Slack's Workflow Builder ran on an account, and the run answering it, until Slack hears its outputs or its error.
 *
 * @property ?array<string, mixed> $inputs
 * @property ?string $token
 * @property SlackStepStatus $status
 * @property ?array<string, mixed> $outputs
 * @property-read ChannelAccount $account
 * @property-read ?Run $run
 */
#[Fillable(['account_id', 'function_execution_id', 'callback_id', 'inputs', 'token', 'run_id', 'status', 'outputs', 'error'])]
#[Hidden(['token'])]
class SlackWorkflowStep extends Model
{
    use HasUuids;

    /**
     * Get the account.
     *
     * @return BelongsTo<ChannelAccount, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(ChannelAccount::class, 'account_id');
    }

    /**
     * Get the run answering it.
     *
     * @return BelongsTo<Run, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(Run::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'inputs' => 'array',
            'token' => 'encrypted',
            'status' => SlackStepStatus::class,
            'outputs' => 'array',
        ];
    }
}
