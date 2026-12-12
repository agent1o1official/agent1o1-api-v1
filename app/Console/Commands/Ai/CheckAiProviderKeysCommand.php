<?php

declare(strict_types=1);

namespace App\Console\Commands\Ai;

use App\Enums\Ai\AiProviderCredentialStatus;
use App\Jobs\Ai\CheckAiProviderKeyJob;
use App\Models\Ai\AiProviderCredential;
use App\Services\Ai\Providers\AiProviderSettings;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/** Queue a check of every working AI provider key not checked recently. */
#[Signature('ai-credentials:check {--hours= : Re-check keys not checked within this many hours}')]
#[Description('Queue a check for AI provider keys not checked recently')]
final class CheckAiProviderKeysCommand extends Command
{
    /** Execute the console command. */
    public function handle(AiProviderSettings $settings): int
    {
        $hours = $this->option('hours');
        $staleBefore = now()->subHours(is_numeric($hours) ? (int) $hours : config()->integer('byok.recheck_after_hours', 6));
        $count = 0;

        AiProviderCredential::query()
            ->where('validation_status', '!=', AiProviderCredentialStatus::Invalid)
            ->whereIn('execution_provider', $settings->enabledProviders())
            ->where(fn (Builder $query): Builder => $query->whereNull('last_validated_at')->orWhere('last_validated_at', '<', $staleBefore))
            ->each(function (AiProviderCredential $credential) use (&$count): void {
                dispatch(new CheckAiProviderKeyJob($credential->id));
                $count++;
            });

        $this->components->info("Queued {$count} AI provider key checks.");

        return self::SUCCESS;
    }
}
