<?php

declare(strict_types=1);

namespace App\Services\Orb\Style;

use App\Ai\Agents\Orb\StyleLearnerAgent;
use App\Data\Ai\AiCallRequest;
use App\Enums\Orb\FeedbackRating;
use App\Enums\Orb\FeedbackStatus;
use App\Enums\Orb\StyleKind;
use App\Enums\Orb\StyleSource;
use App\Models\Orb\MessageFeedback;
use App\Models\Orb\OrbSettings;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Calls\AiCalls;
use App\Services\Ai\Catalog\WorkspaceModels;
use App\Services\Integrations\Nodes\Cast;
use Laravel\Ai\Responses\StructuredAgentResponse;

/** Turn a comment on a reply into a lasting style change, or decide it isn't one; only for members who agreed to Orb learning their style. */
final readonly class StyleLearner
{
    public function __construct(private AiCalls $calls, private WorkspaceModels $models, private StyleProfiles $profiles) {}

    /** Learn from one piece of feedback. */
    public function learn(MessageFeedback $feedback): void
    {
        if ($feedback->status !== FeedbackStatus::Pending || OrbSettings::for($feedback->workspace_id, $feedback->user_id)->style_learning !== true) {
            $feedback->update(['status' => FeedbackStatus::Kept]);

            return;
        }

        $workspace = Workspace::query()->findOrFail($feedback->workspace_id);
        $outcome = $this->calls->run(
            new AiCallRequest($workspace, 'orb_style', userId: $feedback->user_id, model: $this->models->default($workspace->id)->slug ?? config()->string('orb.model_catalog'), chargedFor: $feedback, reason: config()->string('orb.name').' learning your style'),
            fn (array $providers): StructuredAgentResponse => new StyleLearnerAgent()->prompt($this->prompt($feedback), provider: $providers),
        );
        $result = $outcome->result->toArray();
        $kind = StyleKind::tryFrom(Cast::string($result['kind'] ?? ''));
        $notes = trim(Cast::string($result['notes'] ?? ''));

        if (($result['change'] ?? false) !== true || $kind === null || $notes === '') {
            $feedback->update(['status' => FeedbackStatus::Kept]);

            return;
        }

        $reason = Cast::string($result['reason'] ?? '');
        $revision = $this->profiles->update($feedback->workspace_id, $feedback->user_id, $kind, $notes, StyleSource::Feedback, $reason);
        $feedback->update(['status' => FeedbackStatus::Applied, 'applied_change' => ['kind' => $kind->value, 'version' => $revision->version, 'reason' => $reason]]);
    }

    /** Give the learner the notes so far, the reply and what was said about it. */
    private function prompt(MessageFeedback $feedback): string
    {
        $notes = array_map(fn (StyleKind $kind): string => "Current {$kind->value} notes:\n".($this->profiles->notes($feedback->workspace_id, $feedback->user_id, $kind) ?? '(none yet)'), StyleKind::cases());

        return implode("\n\n", [
            ...$notes,
            "The reply:\n".mb_substr($feedback->message->content, 0, 4000),
            'Rating: '.($feedback->rating === FeedbackRating::Up ? 'good' : 'not good'),
            "Their comment:\n{$feedback->comment}",
        ]);
    }
}
