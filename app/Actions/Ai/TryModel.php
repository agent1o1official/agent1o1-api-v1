<?php

declare(strict_types=1);

namespace App\Actions\Ai;

use App\Data\Ai\AiCallOutcome;
use App\Data\Ai\AiCallRequest;
use App\Exceptions\Ai\ModelTrialFailed;
use App\Exceptions\Ai\ModelUnavailable;
use App\Exceptions\Billing\CostLimitReached;
use App\Exceptions\Billing\InsufficientCredits;
use App\Jobs\Ai\CheckAiProviderKeyJob;
use App\Models\Ai\AiProviderCredential;
use App\Models\Ai\ModelCatalog;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Calls\AiCalls;
use App\Services\Ai\Catalog\WorkspaceModels;
use App\Services\Ai\Providers\AiProviderSettings;
use App\Services\Ai\Routing\KeyRegistry;
use App\Services\Billing\Credits\CreditGate;
use Laravel\Ai\AnonymousAgent;
use Laravel\Ai\Exceptions\FailoverableException;
use Laravel\Ai\Exceptions\InvalidApiKeyException;
use Laravel\Ai\Responses\AgentResponse;
use Throwable;

/**
 * Send one message to a model from the model picker, charged as a model trial.
 */
final readonly class TryModel
{
    private const string INSTRUCTIONS = "You are being tried out in a model picker. Answer the user's message helpfully and concisely.";

    public function __construct(
        private AiCalls $calls,
        private WorkspaceModels $models,
        private CreditGate $creditGate,
        private AiProviderSettings $settings,
    ) {}

    /**
     * Try the model.
     *
     * @return AiCallOutcome<AgentResponse>
     *
     * @throws ModelTrialFailed
     * @throws ModelUnavailable
     * @throws CostLimitReached
     * @throws InsufficientCredits
     */
    public function handle(Workspace $workspace, User $user, ModelCatalog $model, string $prompt): AiCallOutcome
    {
        if (! $this->models->allows($workspace->id, $model->id)) {
            throw ModelTrialFailed::notAllowed();
        }

        $this->creditGate->assertCanSpend($workspace);
        $tried = [];

        try {
            return $this->calls->run(
                new AiCallRequest($workspace, 'model_trial', userId: $user->id, model: $model->slug, reason: "Model trial ({$model->display_name})"),
                function (array $providers) use ($prompt, &$tried): AgentResponse {
                    $tried = $providers;

                    return new AnonymousAgent(self::INSTRUCTIONS, [], [])->prompt($prompt, provider: $providers);
                },
            );
        } catch (ModelUnavailable|CostLimitReached $refused) {
            throw $refused;
        } catch (FailoverableException) {
            throw ModelTrialFailed::busy($model);
        } catch (InvalidApiKeyException $rejected) {
            $credential = $this->rejectedKey($tried);

            if (! $credential instanceof AiProviderCredential) {
                report($rejected);

                throw ModelTrialFailed::noAnswer($model);
            }

            dispatch(new CheckAiProviderKeyJob($credential->id));

            throw ModelTrialFailed::keyRejected($this->settings->label($credential->execution_provider));
        } catch (Throwable $failure) {
            report($failure);

            throw ModelTrialFailed::noAnswer($model);
        }
    }

    /**
     * Get the workspace key the call led with, if it led with one.
     *
     * @param  array<string, string>  $providers
     */
    private function rejectedKey(array $providers): ?AiProviderCredential
    {
        $lead = array_key_first($providers);

        return $lead !== null && KeyRegistry::isOwnKey($lead) ? AiProviderCredential::query()->find(substr($lead, strlen(KeyRegistry::PREFIX))) : null;
    }
}
