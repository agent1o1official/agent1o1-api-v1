<?php

declare(strict_types=1);

namespace App\Http\Resources\Channels;

use App\Enums\Channels\ChannelKind;
use App\Models\Channels\ChannelAccount;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A connected account, without its credentials or webhook secret.
 *
 * @mixin ChannelAccount
 */
final class ChannelAccountResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind->value,
            'kind_label' => $this->kind->label(),
            'name' => $this->name,
            'external_id' => $this->external_id,
            'status' => $this->status->value,
            'destination' => $this->destination,
            'destination_id' => $this->destination_id,
            'uses_platform_app' => $this->usesPlatformApp(),
            'has_own_keys' => $this->hasOwnKeys(),
            'chat_url' => $this->when($this->kind === ChannelKind::Telegram, fn (): ?string => filled($this->settings['username'] ?? null) ? 'https://t.me/'.Cast::string($this->settings['username']) : null),
            'template_name' => $this->when($this->kind === ChannelKind::WhatsApp, fn (): ?string => $this->credential('template_name')),
            'template_language' => $this->when($this->kind === ChannelKind::WhatsApp, fn (): ?string => $this->credential('template_language')),
            'answers_groups' => $this->when($this->kind === ChannelKind::Telegram, fn (): bool => ($this->settings['answers_groups'] ?? true) !== false),
            'allow_chat_approvals' => $this->when(in_array($this->kind, [ChannelKind::Slack, ChannelKind::Teams, ChannelKind::Discord, ChannelKind::Telegram], true), fn (): bool => ($this->settings['allow_chat_approvals'] ?? false) === true),
            'conversations_count' => $this->whenCounted('conversations'),
            'created_at' => $this->created_at,
        ];
    }
}
