<?php

declare(strict_types=1);

namespace App\Enums\Ai;

/** Whether an AI provider key last worked when checked. */
enum AiProviderCredentialStatus: string
{
    case Unvalidated = 'unvalidated';
    case Valid = 'valid';
    case Invalid = 'invalid';
}
