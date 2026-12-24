<?php

declare(strict_types=1);

namespace App\Actions\Runs;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Workspaces\AuditAction;
use App\Exceptions\Runs\RunNotShareable;
use App\Models\Auth\User;
use App\Models\Runs\Run;
use App\Models\Runs\RunShare;
use App\Services\Runs\RunShares;
use Illuminate\Support\Str;

/** Turn on a run's public link, or change what it shows. */
final readonly class ShareRun
{
    public function __construct(private RunShares $shares, private RecordAuditEvent $audit) {}

    /**
     * Create or update the link; a revoked or expired one gets a new token so the old URL stays dead.
     *
     * @param  array{show_input?: bool, show_output?: bool, show_steps?: bool, show_branding?: bool, expires_in_days?: ?int}  $settings
     *
     * @throws RunNotShareable
     */
    public function handle(Run $run, User $actor, array $settings): RunShare
    {
        throw_unless($this->shares->canShare($run), RunNotShareable::class);

        $share = $run->share()->first();
        $isNew = $share === null || ! $share->isActive();
        $share ??= new RunShare(['workspace_id' => $run->workspace_id, 'run_id' => $run->id]);

        $values = array_intersect_key($settings, array_flip(['show_input', 'show_output', 'show_steps', 'show_branding']));

        if (($values['show_branding'] ?? true) === false && ! $this->shares->canRemoveBranding($run)) {
            $values['show_branding'] = true;
        }

        $share->fill($values);

        if (array_key_exists('expires_in_days', $settings)) {
            $share->expires_at = $settings['expires_in_days'] === null ? null : now()->addDays($settings['expires_in_days']);
        }

        if ($isNew) {
            $share->forceFill([
                'token' => Str::random(RunShares::TOKEN_LENGTH),
                'created_by' => $actor->id,
                'revoked_at' => null,
                'revoked_reason' => null,
                'view_count' => 0,
                'last_viewed_at' => null,
            ]);

            if (! array_key_exists('expires_in_days', $settings) && $share->expires_at?->isPast()) {
                $share->expires_at = null;
            }
        }

        $share->save();

        $this->audit->handle($run->workspace, $isNew ? AuditAction::RunShared : AuditAction::RunShareUpdated, $run, [
            'run_share_id' => $share->id,
            'show_input' => $share->show_input,
            'show_output' => $share->show_output,
            'show_steps' => $share->show_steps,
            'expires_at' => $share->expires_at?->toIso8601String(),
        ]);

        return $share;
    }
}
