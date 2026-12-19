<?php

declare(strict_types=1);

namespace App\Enums\Auth;

/** The kind of work a member does, asked during onboarding to tailor what they see. */
enum JobRole: string
{
    case Founder = 'founder';
    case Sales = 'sales';
    case Marketing = 'marketing';
    case Operations = 'operations';
    case Support = 'support';
    case Engineering = 'engineering';
    case Product = 'product';
    case Security = 'security';
    case Hr = 'hr';
    case Legal = 'legal';
    case Finance = 'finance';
    case Other = 'other';
}
