<?php

declare(strict_types=1);

namespace App\Http\Requests\Workspaces;

use App\Enums\Workspaces\AuditAction;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/** Validate the filters for a workspace's audit trail. */
final class IndexAuditLogsRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|Enum|string>>
     */
    public function rules(): array
    {
        return [
            'action' => ['sometimes', Rule::enum(AuditAction::class)],
            'actor_id' => ['sometimes', 'uuid'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after_or_equal:from'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    /** Get the earliest moment to list, in UTC. */
    public function createdFrom(): ?CarbonImmutable
    {
        return $this->filled('from') ? CarbonImmutable::parse($this->string('from')->toString())->utc() : null;
    }

    /** Get the latest moment to list, in UTC; a date without a time includes that whole day. */
    public function createdUntil(): ?CarbonImmutable
    {
        if (! $this->filled('to')) {
            return null;
        }

        $to = $this->string('to')->toString();
        $moment = CarbonImmutable::parse($to)->utc();

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) === 1 ? $moment->endOfDay() : $moment;
    }
}
