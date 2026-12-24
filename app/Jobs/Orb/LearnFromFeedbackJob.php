<?php

declare(strict_types=1);

namespace App\Jobs\Orb;

use App\Enums\Orb\FeedbackStatus;
use App\Models\Orb\MessageFeedback;
use App\Services\Orb\Style\StyleLearner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Read one comment on a reply for a lasting style change; a failure only leaves the feedback as it is. */
final class LearnFromFeedbackJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $feedbackId) {}

    /** Read it. */
    public function handle(StyleLearner $learner): void
    {
        $feedback = MessageFeedback::query()->with('message')->find($this->feedbackId);

        if (! $feedback instanceof MessageFeedback) {
            return;
        }

        try {
            $learner->learn($feedback);
        } catch (Throwable $exception) {
            report($exception);
            $feedback->update(['status' => FeedbackStatus::Kept]);
        }
    }
}
