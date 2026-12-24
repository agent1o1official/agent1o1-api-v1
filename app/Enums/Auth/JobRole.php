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

    /**
     * Get the template categories that suit this kind of work.
     *
     * @return list<string>
     */
    public function templateCategories(): array
    {
        return match ($this) {
            self::Sales => ['Sales & Outreach'],
            self::Marketing => ['Marketing & Content'],
            self::Operations, self::Product => ['Productivity & Ops', 'Data & Analytics'],
            self::Support => ['Support & Success'],
            self::Engineering, self::Security => ['Engineering & IT'],
            self::Hr => ['HR & Recruiting'],
            self::Legal => ['Legal & Compliance'],
            self::Finance => ['Finance & Accounting'],
            self::Founder, self::Other => [],
        };
    }
}
