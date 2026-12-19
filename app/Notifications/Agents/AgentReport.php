<?php

declare(strict_types=1);

namespace App\Notifications\Agents;

use App\Enums\Notifications\NotificationType;
use App\Models\Agents\AgentConversation;
use App\Notifications\AppNotification;
use App\Services\Artifacts\DocumentRenderer;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Override;

/** Send a scheduled agent's reply to the people its trigger names: in full by email, and as a short note in the app. */
final class AgentReport extends AppNotification
{
    public function __construct(AgentConversation $conversation, private readonly string $report, private readonly string $turnId, ?string $subject, private readonly bool $attachPdf)
    {
        parent::__construct(
            type: NotificationType::AgentReportReady,
            title: $subject ?? "{$conversation->agent->name}: report for ".now($conversation->workspace->timezone ?? 'UTC')->toFormattedDateString(),
            body: Str::limit(Str::squish($report), 300),
            data: ['agent_id' => $conversation->agent_id, 'conversation_id' => $conversation->id],
            workspaceId: $conversation->workspace_id,
        );
    }

    /** Get a key that makes the report send once per person. */
    #[Override]
    public function idempotencyKey(): string
    {
        return "agent-report:{$this->turnId}";
    }

    /** Get the email: the whole report, with a PDF of it when asked. */
    #[Override]
    public function toMail(object $notifiable): MailMessage
    {
        $mail = $this->mailMessage($notifiable)->line(new HtmlString(Str::markdown($this->report, ['html_input' => 'strip', 'allow_unsafe_links' => false])));
        $url = $this->actionUrl();

        if ($this->attachPdf) {
            $mail->attachData(resolve(DocumentRenderer::class)->pdf($this->report), (Str::slug($this->title) ?: 'report').'.pdf', ['mime' => 'application/pdf']);
        }

        return $url === null ? $mail : $mail->action('Open the conversation', $url);
    }
}
