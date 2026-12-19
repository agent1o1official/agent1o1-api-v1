<?php

declare(strict_types=1);

namespace App\Enums\Ai;

/** How an AI call ended: it worked, it failed, or it failed and the next provider took over. */
enum AiCallStatus: string
{
    case Ok = 'ok';
    case Failed = 'failed';
    case FailedOver = 'failed_over';
}
