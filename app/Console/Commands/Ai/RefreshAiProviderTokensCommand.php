<?php

declare(strict_types=1);

namespace App\Console\Commands\Ai;

use App\Enums\Ai\AiProviderAuthMethod;
use App\Enums\Ai\AiProviderCredentialStatus;
use App\Jobs\Ai\RefreshAiProviderTokenJob;
use App\Models\Ai\AiProviderCredential;
use App\Services\Ai\Providers\AiProviderSettings;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Queue a renewal of every one-click AI provider connection that runs out soon. */
#[Signature('ai-credentials:refresh-tokens')]
#[Description('Queue a renewal for AI provider connections that expire soon')]
final class RefreshAiProviderTokensCommand extends Command
{
    /** Execute the console command. */
    public function handle(AiProviderSettings $settings): int
    {
        $count = 0;

        AiProviderCredential::query()
            ->where('auth_method', AiProviderAuthMethod::OAuth)
            ->where('validation_status', '!=', AiProviderCredentialStatus::Invalid)
            ->whereIn('execution_provider', $settings->enabledProviders())
            ->whereNotNull('token_expires_at')
            ->where('token_expires_at', '<=', now()->addSeconds(config()->integer('byok.connect.refresh_before_seconds', 900)))
            ->each(function (AiProviderCredential $credential) use (&$count): void {
                dispatch(new RefreshAiProviderTokenJob($credential->id));
                $count++;
            });

        $this->components->info("Queued {$count} AI provider token renewals.");

        return self::SUCCESS;
    }
}
