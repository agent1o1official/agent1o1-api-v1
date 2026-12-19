<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Admin\BroadcastCampaign;
use Illuminate\Validation\Rule;
use Override;

/** Validate a broadcast campaign draft. */
final class CampaignRequest extends AdminRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        $required = $this->route('campaign') instanceof BroadcastCampaign ? 'sometimes' : 'required';

        return [
            'name' => [$required, 'string', 'max:120'],
            'category' => ['sometimes', Rule::in(['marketing', 'service'])],
            'subject' => [$required, 'string', 'max:160'],
            'body' => [$required, 'string', 'max:10000'],
            'action_label' => ['sometimes', 'nullable', 'string', 'max:40'],
            'action_url' => ['sometimes', 'nullable', 'url:https', 'max:2048'],
            'channel' => ['sometimes', Rule::in(['email', 'in_app', 'both'])],
            'notification_summary' => ['sometimes', 'nullable', 'string', 'max:500'],
            'scheduled_at' => ['sometimes', 'nullable', 'date', 'after:now'],
            ...$this->audienceRules(),
        ];
    }

    /**
     * Get the details given.
     *
     * @return array<string, mixed>
     */
    public function details(): array
    {
        return $this->validated();
    }
}
