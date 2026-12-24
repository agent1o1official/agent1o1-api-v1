<?php

declare(strict_types=1);

namespace App\Rules;

use App\Services\Http\SafeHttp;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Accept only URLs we may call: http or https, resolving to public addresses. */
final class SafeOutboundUrl implements ValidationRule
{
    /** Run the validation rule. */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $problem = is_string($value) ? resolve(SafeHttp::class)->problemWith($value) : 'The URL must be a string.';

        if ($problem !== null) {
            $fail($problem);
        }
    }
}
