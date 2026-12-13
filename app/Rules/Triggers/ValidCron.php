<?php

declare(strict_types=1);

namespace App\Rules\Triggers;

use Closure;
use Cron\CronExpression;
use Illuminate\Contracts\Validation\ValidationRule;

/** Accept only a cron expression a schedule can run on. */
final class ValidCron implements ValidationRule
{
    /** Run the validation rule. */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! CronExpression::isValidExpression($value)) {
            $fail('The :attribute is not a valid cron expression.');
        }
    }
}
