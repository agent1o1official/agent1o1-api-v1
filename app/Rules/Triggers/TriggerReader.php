<?php

declare(strict_types=1);

namespace App\Rules\Triggers;

use App\Contracts\Integrations\SupportsTriggerMode;
use App\Services\Integrations\Registry\NodeRegistry;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Accept only an app reader a trigger can check for new items, so a wrong one is refused now and not by its first failed checks. */
final class TriggerReader implements ValidationRule
{
    public const string MESSAGE = 'That app event can\'t start a trigger.';

    /** Run the validation rule. */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::accepts($value)) {
            $fail(self::MESSAGE);
        }
    }

    /** Determine whether a node type can act as a trigger. */
    public static function accepts(mixed $type): bool
    {
        $registry = resolve(NodeRegistry::class);

        return is_string($type) && $registry->has($type) && $registry->resolve($type) instanceof SupportsTriggerMode;
    }
}
