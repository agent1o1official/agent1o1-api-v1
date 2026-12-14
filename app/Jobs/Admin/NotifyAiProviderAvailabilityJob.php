<?php

declare(strict_types=1);

namespace App\Jobs\Admin;

use App\Actions\Notifications\SendNotification;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Enums\Workspaces\Role;
use App\Models\Ai\AiProviderCredential;
use App\Models\Auth\User;
use App\Notifications\Ai\AiProviderAvailability;
use App\Services\Ai\Providers\AiProviderSettings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Tries;

/** Tell every workspace holding keys for a provider that super admins turned those keys off or back on: the key's owner, and the owners and admins for a team key. */
#[Tries(1)]
final class NotifyAiProviderAvailabilityJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $provider, public readonly bool $available, public readonly ?string $message = null) {}

    /** Execute the job. */
    public function handle(SendNotification $send, AiProviderSettings $settings): void
    {
        $label = $settings->label($this->provider);
        $credentials = AiProviderCredential::query()->where('execution_provider', $this->provider)->with(['workspace', 'creator'])->get()->groupBy('workspace_id');

        foreach ($credentials as $group) {
            $workspace = $group->first()?->workspace;

            if ($workspace === null) {
                continue;
            }

            $recipients = $group->pluck('creator')->filter(fn (mixed $user): bool => $user instanceof User)->values();

            if ($group->contains(fn (AiProviderCredential $credential): bool => $credential->scope === ConnectorCredentialScope::Team)) {
                $recipients = $recipients->merge($workspace->users()->wherePivotIn('role', [Role::Owner->value, Role::Admin->value])->get());
            }

            $send->handle($recipients, new AiProviderAvailability($workspace, $label, $this->available, $this->message));
        }
    }
}
