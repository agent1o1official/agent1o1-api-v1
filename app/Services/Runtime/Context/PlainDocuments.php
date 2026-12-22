<?php

declare(strict_types=1);

namespace App\Services\Runtime\Context;

use App\Models\Artifacts\Artifact;
use App\Services\Ai\UntrustedContent;
use Closure;
use Laravel\Ai\AiManager;
use Laravel\Ai\Files\Base64Document;
use Laravel\Ai\Files\Document;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\PendingStep;
use Laravel\Ai\Providers\Provider;

/**
 * Put attached documents in the message as text for a provider that takes images only, since it refuses the whole call otherwise.
 *
 * It works per step, so when a call moves to another provider each one gets
 * the files the way it reads them. A PDF has no text to give, so the model is
 * told it can't open it. The text of all the files in a step shares one limit,
 * newest first, so a long chat can't grow the call without end.
 */
final readonly class PlainDocuments
{
    private const int MAX_CHARS = 120000;

    /**
     * Create a new plain documents instance.
     */
    public function __construct(private AiManager $ai) {}

    /** Give the step its messages the way its provider reads them. */
    public function handle(PendingStep $step, Closure $next): mixed
    {
        $provider = $this->ai->textProvider($step->provider);

        if (! $provider instanceof Provider || ! in_array($provider->driver(), config()->array('ai.image_only_drivers'), true)) {
            return $next($step);
        }

        $budget = self::MAX_CHARS;
        $plain = [];

        foreach (array_reverse($step->messages) as $message) {
            $plain[] = $this->plain($message, $budget);
        }

        return $next($step->withMessages(array_reverse($plain)));
    }

    /** Move a message's documents into its text, leaving its images attached. */
    private function plain(Message $message, int &$budget): Message
    {
        if (! $message instanceof UserMessage) {
            return $message;
        }

        $parts = [(string) $message->content];
        $others = [];

        foreach ($message->attachments as $file) {
            if ($file instanceof Document) {
                $parts[] = $this->text($file, $budget);
            } else {
                $others[] = $file;
            }
        }

        return count($parts) === 1 ? $message : new UserMessage(trim(implode("\n\n", $parts)), $others);
    }

    /** Get a document as text, marked as data, or a note that it can't be opened or fit. */
    private function text(Document $file, int &$budget): string
    {
        $name = $file->name() ?? 'document';
        $type = (string) $file->mimeType();

        if (! $file instanceof Base64Document || ! str_starts_with($type, 'text/') && ! in_array($type, Artifact::TEXT_MIME_TYPES, true)) {
            return "(You can't open {$name}: this model reads images and text only. Say so, and suggest another model or a Word or text copy.)";
        }

        if ($budget <= 0) {
            return "(You can't read {$name}: the files sent with this chat are already as much as fits. Say so, and ask for the part that matters.)";
        }

        $content = $file->content();
        $kept = mb_substr($content, 0, $budget);
        $budget -= mb_strlen($kept);

        return "{$name}:\n".UntrustedContent::wrap('attached_file', $kept.($kept === $content ? '' : "\n[cut short: the file goes on]"));
    }
}
