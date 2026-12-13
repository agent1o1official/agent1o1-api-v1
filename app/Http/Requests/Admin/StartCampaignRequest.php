<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Override;

/** Validate starting a campaign: the count previewed, a reason and a fresh code. */
final class StartCampaignRequest extends StepUpRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        return [...parent::rules(), 'expected_count' => ['required', 'integer', 'min:1']];
    }
}
