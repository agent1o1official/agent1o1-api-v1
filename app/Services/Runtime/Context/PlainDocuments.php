<?php

declare(strict_types=1);

namespace App\Services\Runtime\Context;

use App\Services\Ai\UntrustedContent;
use Closure;
use Illuminate\Support\Str;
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
 * told it can't open it.
 */
final readonly class PlainDocuments
{
    /** @var list<string> the drivers whose chat API takes no documents */
    private const array IMAGES_ONLY = ['openai-compatible', 'deepseek', 'groq', 'ollama'];

    private const int MAX_CHARS = 120000;

    public function __construct(private AiManager $ai) {}

    /** Give the step its messages the way its provider reads them. */
    public function handle(PendingStep $step, Closure $next): mixed
    {
        $provider = $this->ai->textProvider($step->provider);

        if (! $provider instanceof Provider || ! in_array($provider->driver(), self::IMAGES_ONLY, true)) {
            return $next($step);
        }

        return $next($step->withMessages(array_map($this->plain(...), $step->messages)));
    }

    /** Move a message's documents into its text, leaving its images attached. */
    private function plain(Message $message): Message
    {
        if (! $message instanceof UserMessage) {
            return $message;
        }

        $parts = [(string) $message->content];
        $others = [];

        foreach ($message->attachments as $file) {
            if ($file instanceof Document) {
                $parts[] = $this->text($file);
            } else {
                $others[] = $file;
            }
        }

        return count($parts) === 1 ? $message : new UserMessage(trim(implode("\n\n", $parts)), $others);
    }

    /** Get a document as text, marked as data, or a note that it can't be opened. */
    private function text(Document $file): string
    {
        $name = $file->name() ?? 'document';

        if (! $file instanceof Base64Document || ! str_starts_with((string) $file->mimeType(), 'text/')) {
            return "(You can't open {$name}: this model reads images and text only. Say so, and suggest another model or a Word or text copy.)";
        }

        return "{$name}:\n".UntrustedContent::wrap('attached_file', Str::limit($file->content(), self::MAX_CHARS, "\n[cut short: the file goes on]"));
    }
}
