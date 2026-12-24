<?php

declare(strict_types=1);

namespace App\Actions\Workflows\Builder;

use App\Enums\Workflows\BuilderMessageMode;
use App\Enums\Workflows\BuilderMessageStatus;
use App\Exceptions\Billing\InsufficientCredits;
use App\Exceptions\Workflows\BuilderConflict;
use App\Jobs\Workflows\ProcessBuilderMessageJob;
use App\Models\Auth\User;
use App\Models\Workflows\WorkflowBuilderMessage;
use App\Models\Workflows\WorkflowBuilderSession;
use App\Services\Billing\Credits\CreditGate;
use App\Services\Workflows\Builder\BuilderModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Save a member's message and a pending reply, then answer it on the queue; one turn at a time per session.
 *
 * The member follows the reply on the session's channel or by reading the returned message.
 */
final readonly class SendBuilderMessage
{
    public function __construct(
        private CreditGate $creditGate,
        private BuilderModels $models,
    ) {}

    /**
     * Send it, getting the pending reply.
     *
     * @param  ?array{nodes?: list<string>, credentials?: list<string>}  $context
     * @param  list<string>  $attachments  workspace files sent with it
     *
     * @throws BuilderConflict
     * @throws InsufficientCredits
     * @throws ValidationException
     */
    public function handle(WorkflowBuilderSession $session, User $sender, string $message, BuilderMessageMode $mode = BuilderMessageMode::Build, ?array $context = null, ?string $modelCatalogId = null, array $attachments = []): WorkflowBuilderMessage
    {
        $session->assertEditable();
        $this->creditGate->assertCanSpend($session->workspace);
        $this->models->assertAvailableFor($session->workspace_id, $sender->id);

        [$userMessage, $reply] = DB::transaction(function () use ($session, $sender, $message, $mode, $context, $modelCatalogId, $attachments): array {
            WorkflowBuilderSession::query()->whereKey($session->id)->lockForUpdate()->first();
            $session->failStaleReplies();

            if ($session->hasReplyInFlight()) {
                throw BuilderConflict::replyInProgress();
            }

            $userMessage = $session->messages()->create(['role' => 'user', 'mode' => $mode, 'context' => $context, 'model_catalog_id' => $modelCatalogId, 'user_id' => $sender->id, 'content' => $message, 'attachments' => $attachments === [] ? null : array_values(array_unique($attachments))]);
            $reply = $session->messages()->create(['role' => 'assistant', 'mode' => $mode, 'content' => '', 'processing_status' => BuilderMessageStatus::Pending]);
            $session->forceFill(['last_activity_at' => now()])->save();

            return [$userMessage, $reply];
        });

        dispatch(new ProcessBuilderMessageJob($session->id, $userMessage->id, $reply->id))->afterCommit();

        return $reply->refresh();
    }
}
