<?php

declare(strict_types=1);

namespace App\Enums\Admin;

/**
 * What a discovered provider model is for. Only chat models are imported
 * into the catalog unless an import asks for the rest too.
 */
enum ProviderModelKind: string
{
    /** Takes a conversation and answers in text: what the catalog is for. */
    case Chat = 'chat';

    /** Turns text into vectors. */
    case Embedding = 'embedding';

    /** Generates images. */
    case Image = 'image';

    /** Speech in or out: transcription, text to speech, realtime audio. */
    case Audio = 'audio';

    /** Classifies content as safe or not. */
    case Moderation = 'moderation';

    /** Anything else (rerankers, video, ...). */
    case Other = 'other';
}
