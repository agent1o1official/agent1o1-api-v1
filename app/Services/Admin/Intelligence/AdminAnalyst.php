<?php

declare(strict_types=1);

namespace App\Services\Admin\Intelligence;

use App\Ai\Agents\Admin\AdminAnalystAgent;
use App\Exceptions\Admin\AdminRefused;
use App\Models\Admin\SuperAdmin;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Ai\Calls\AiCallContext;
use App\Services\Ai\Catalog\ModelCatalogResolver;
use RuntimeException;

/**
 * Put an operator's question to the analyst agent and return its answer with the tools it used.
 *
 * The question is audited; the calls run on the platform's own key, recorded
 * in the call ledger under the admin_analyst feature, never billed to a
 * customer.
 */
final readonly class AdminAnalyst
{
    public function __construct(private ModelCatalogResolver $catalog, private AiCallContext $context, private AdminAudit $audit) {}

    /**
     * Ask it.
     *
     * @return array{answer: string, tools: list<string>}
     *
     * @throws AdminRefused
     */
    public function ask(SuperAdmin $actor, string $question): array
    {
        try {
            $provider = $this->catalog->providerChain(config()->string('model_operations.analyst.model'));
        } catch (RuntimeException) {
            throw new AdminRefused('The analyst model has no enabled route. Set one in Models.', 422);
        }

        $response = $this->context->run(['feature' => 'admin_analyst', 'user_id' => $actor->id], fn (): mixed => new AdminAnalystAgent()->prompt($question, provider: $provider));
        $tools = [];

        foreach ($response->steps as $step) {
            foreach ($step->toolCalls as $call) {
                $tools[] = $call->name;
            }
        }

        $tools = array_values(array_unique($tools));
        $this->audit->record($actor, 'intelligence.analyst.asked', null, null, ['question' => mb_substr($question, 0, 500), 'tools' => $tools]);

        return ['answer' => (string) $response->text, 'tools' => $tools];
    }
}
