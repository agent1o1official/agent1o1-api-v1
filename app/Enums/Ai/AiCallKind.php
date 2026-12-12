<?php

declare(strict_types=1);

namespace App\Enums\Ai;

/** What an AI call made: text, embeddings, an image, speech or a transcription. */
enum AiCallKind: string
{
    case Text = 'text';
    case Embeddings = 'embeddings';
    case Image = 'image';
    case Audio = 'audio';
    case Transcription = 'transcription';
}
