<?php

declare(strict_types=1);

namespace App\Http\Requests\Notifications;

use App\Enums\Notifications\NotificationCategory;
use App\Enums\Notifications\NotificationScope;
use App\Enums\Notifications\NotificationType;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validate notification setting changes.
 *
 * A key is an event or a category; only ones people may change, and of the
 * right scope (the account, or a workspace), are accepted.
 */
final class UpdateNotificationPreferencesRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|Closure|string>>
     */
    public function rules(): array
    {
        $scope = $this->route('workspace') === null ? NotificationScope::Account : NotificationScope::Workspace;

        return [
            'preferences' => ['required', 'array', 'min:1'],
            'preferences.*.key' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail) use ($scope): void {
                if (! is_string($value) || ! self::acceptsKey($value, $scope)) {
                    $fail("This notification setting can't be changed here.");
                }
            }],
            'preferences.*.in_app' => ['sometimes', 'boolean'],
            'preferences.*.email' => ['sometimes', 'boolean'],
            'preferences.*.email_digest' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Get the changes.
     *
     * @return list<array{key: string, in_app?: bool, email?: bool, email_digest?: bool}>
     */
    public function changes(): array
    {
        $changes = [];

        foreach ($this->array('preferences') as $preference) {
            $preference = is_array($preference) ? $preference : [];
            $changes[] = array_filter([
                'key' => is_string($preference['key'] ?? null) ? $preference['key'] : '',
                'in_app' => isset($preference['in_app']) ? (bool) $preference['in_app'] : null,
                'email' => isset($preference['email']) ? (bool) $preference['email'] : null,
                'email_digest' => isset($preference['email_digest']) ? (bool) $preference['email_digest'] : null,
            ], fn (mixed $value): bool => $value !== null);
        }

        return $changes;
    }

    /** Determine whether a key can be changed at a scope. */
    public static function acceptsKey(string $key, NotificationScope $scope): bool
    {
        $events = array_filter(NotificationType::cases(), fn (NotificationType $event): bool => $event->definition()->scope === $scope
            && $event->definition()->configurable
            && ! $event->definition()->mandatory);

        $category = NotificationCategory::fromPreferenceKey($key);

        return $category instanceof NotificationCategory
            ? array_any($events, fn (NotificationType $event): bool => $event->definition()->category === $category)
            : array_any($events, fn (NotificationType $event): bool => $event->value === $key);
    }
}
