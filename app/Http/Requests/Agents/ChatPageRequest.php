<?php

declare(strict_types=1);

namespace App\Http\Requests\Agents;

use App\Enums\Agents\DeploymentStatus;
use App\Enums\Channels\ChannelKind;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentDeployment;
use App\Services\Agents\ChatPages\ChatPages;
use App\Services\Channels\Drivers\WebDriver;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validate making or changing an agent's chat page: its link, what visitors see and may do, and its limits. */
final class ChatPageRequest extends FormRequest
{
    private const array DEPLOYMENT = ['status', 'monthly_credit_limit', 'fallback_message'];

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $agent = $this->route('agent');
        $page = $agent instanceof Agent ? resolve(ChatPages::class)->ofAgent($agent) : null;

        return [
            'slug' => ['sometimes', 'string', 'regex:'.WebDriver::SLUG_PATTERN, Rule::notIn(WebDriver::RESERVED), Rule::unique('channel_accounts', 'external_id')->where('kind', ChannelKind::Web->value)->ignore($page instanceof AgentDeployment ? $page->channel_account_id : null)],
            'title' => ['sometimes', 'nullable', 'string', 'max:120'],
            'greeting' => ['sometimes', 'nullable', 'string', 'max:500'],
            'password' => ['sometimes', 'nullable', 'string', 'min:4', 'max:72'],
            'allow_actions' => ['sometimes', 'boolean:strict'],
            'allow_attachments' => ['sometimes', 'boolean:strict'],
            'daily_message_limit' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:'.config()->integer('channels.web.daily_message_limit')],
            'show_branding' => ['sometimes', 'boolean:strict'],
            'status' => ['sometimes', Rule::enum(DeploymentStatus::class)],
            'monthly_credit_limit' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'fallback_message' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * Get the messages for links that can't be used.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'slug.regex' => 'Use 3 to 64 lowercase letters, numbers and single dashes.',
            'slug.not_in' => 'That link is reserved. Pick another.',
            'slug.unique' => 'That link is already taken. Pick another.',
        ];
    }

    /** Get the link asked for, if any. */
    public function slug(): ?string
    {
        return $this->filled('slug') ? $this->string('slug')->toString() : null;
    }

    /**
     * Get the changes to the deployment.
     *
     * @return array{monthly_credit_limit?: ?int, fallback_message?: ?string}
     */
    public function deployment(): array
    {
        /** @var array{monthly_credit_limit?: ?int, fallback_message?: ?string} */
        return $this->safe()->only(self::DEPLOYMENT);
    }

    /**
     * Get the changes to the page's settings.
     *
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        /** @var array<string, mixed> */
        return $this->safe()->except([...self::DEPLOYMENT, 'slug']);
    }
}
