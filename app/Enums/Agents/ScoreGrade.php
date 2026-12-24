<?php

declare(strict_types=1);

namespace App\Enums\Agents;

/** How a scored conversation went: fine, worth a look, or failing something the workspace wants to hear about at once. */
enum ScoreGrade: string
{
    case Pass = 'pass';
    case NeedsReview = 'needs_review';
    case NeedsAttention = 'needs_attention';
}
