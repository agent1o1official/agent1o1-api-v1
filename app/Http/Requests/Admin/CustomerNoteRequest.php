<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Override;

/** Validate a note on a customer. */
final class CustomerNoteRequest extends AdminRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        return ['body' => ['required', 'string', 'max:5000']];
    }
}
