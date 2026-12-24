<?php

declare(strict_types=1);

namespace Tests\Fakes;

use App\Contracts\Runtime\SessionHost;
use App\Data\Runtime\NodeBinding;
use App\Data\Runtime\SubagentTarget;
use App\Enums\Approvals\ApprovalSource;
use App\Enums\Integrations\ActionEffect;
use App\Models\Auth\User;
use App\Models\Runtime\Session;
use App\Models\Runtime\Turn;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** A host standing in for Orb or an agent, with one echo tool. */
final class FakeSessionHost implements SessionHost
{
    public string $model = 'runtime-test-model';

    public bool $allows = true;

    public bool $sandbox = true;

    public ?string $memoryScope = 'fake:memory';

    public ?ActionEffect $threshold = ActionEffect::External;

    /** @var list<NodeBinding> */
    public array $nodes = [];

    /** @var list<SubagentTarget> */
    public array $subagents = [];

    public function key(): string
    {
        return 'fake_host';
    }

    public function instructions(Session $session): string
    {
        return 'You are a test assistant.';
    }

    public function model(Session $session): string
    {
        return $this->model;
    }

    public function tools(Turn $turn): array
    {
        return [new FakeSendTool, new class implements Tool
        {
            public function name(): string
            {
                return 'echo';
            }

            public function description(): string
            {
                return 'Echo the text back.';
            }

            public function handle(Request $request): string
            {
                return 'echo: '.$request->string('text');
            }

            public function schema(JsonSchema $schema): array
            {
                return ['text' => $schema->string()->required()];
            }
        }];
    }

    public function channels(Session $session): array
    {
        return [new PrivateChannel("fake.{$session->id}")];
    }

    public function canAccess(User $user, Session $session): bool
    {
        return $this->allows && $session->user_id === $user->id;
    }

    public function memoryScope(Session $session): ?string
    {
        return $this->memoryScope;
    }

    public function approvalThreshold(Session $session): ?ActionEffect
    {
        return $this->threshold;
    }

    public function approvalSource(): ApprovalSource
    {
        return ApprovalSource::AgentAction;
    }

    public function nodeBindings(Session $session): array
    {
        return $this->nodes;
    }

    public function subagents(Session $session): array
    {
        return $this->subagents;
    }

    public function usesSandbox(Session $session): bool
    {
        return $this->sandbox;
    }

    public function chargeReason(): string
    {
        return 'Fake host';
    }
}
