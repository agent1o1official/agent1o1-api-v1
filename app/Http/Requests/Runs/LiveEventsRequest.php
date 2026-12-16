<?php

declare(strict_types=1);

namespace App\Http\Requests\Runs;

use Illuminate\Foundation\Http\FormRequest;

/** Validate a catch-up on a reply's live events. */
final class LiveEventsRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['after_seq' => ['sometimes', 'integer', 'min:0']];
    }

    /** Get the last event number the app already has. */
    public function afterSeq(): int
    {
        return $this->integer('after_seq');
    }
}
