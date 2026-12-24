<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Override;

/** An audience to count before it is saved on a campaign or announcement. */
final class AudiencePreviewRequest extends AdminRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        return $this->audienceRules();
    }

    /**
     * Get the audience given.
     *
     * @return ?array<string, mixed>
     */
    public function audience(): ?array
    {
        /** @var ?array<string, mixed> */
        return $this->validated('audience');
    }
}
