<?php

declare(strict_types=1);

use App\Services\Admin\System\AiActivityCard;
use App\Services\Admin\System\AiActivityRecorder;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\AiManager;
use Laravel\Ai\AnonymousAgent;
use Laravel\Ai\Contracts\Providers\TextProvider;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Events\ProviderFailedOver;
use Laravel\Ai\Events\StepCompleted;
use Laravel\Ai\Events\ToolFailed;
use Laravel\Ai\Events\ToolInvoked;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Laravel\Ai\Gateway\StepResponse;
use Laravel\Ai\Responses\Data\FinishReason;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Tools\Request;
use Laravel\Pulse\Facades\Pulse;
use Laravel\Pulse\Livewire\Exceptions;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Pulse::startRecording();
    $this->recorder = resolve(AiActivityRecorder::class);
    $this->agent = new AnonymousAgent('Be brief.', [], []);
});

/** Make a finished step of a model for the Pulse card. */
function pulseStep(TextProvider $provider, int $milliseconds, int $inputTokens, int $cacheReads): StepCompleted
{
    return new StepCompleted('inv-1', 0, new AnonymousAgent('Be brief.', [], []), $provider, 'claude-x', true, new StepResponse('', [], FinishReason::Stop, new TextUsage($inputTokens, 10, $cacheReads), new Meta('anthropic', 'claude-x')), $milliseconds);
}

it('shows each model\'s steps, step time, prompt cache use and failovers on Pulse', function (): void {
    $provider = resolve(AiManager::class)->textProvider('anthropic');

    $this->recorder->record(pulseStep($provider, 1200, 1000, 0));
    $this->recorder->record(pulseStep($provider, 800, 1000, 600));
    $this->recorder->record(new ProviderFailedOver($provider, 'claude-x', new ProviderConnectionException('down')));
    Pulse::ingest();

    Livewire::withoutLazyLoading()->test(AiActivityCard::class)->assertSeeInOrder(['anthropic:claude-x', '2', '1,000 ms', '1,200 ms', '30%', '1']);
});

it('shows each tool\'s calls, time and failures on Pulse', function (): void {
    $tool = new class implements Tool
    {
        public function name(): string
        {
            return 'look_up';
        }

        public function description(): string
        {
            return 'Look something up.';
        }

        public function handle(Request $request): string
        {
            return 'ok';
        }

        /** @return array<string, mixed> */
        public function schema(JsonSchema $schema): array
        {
            return [];
        }
    };

    $this->recorder->record(new ToolInvoked('inv-1', 't1', $this->agent, $tool, [], 'ok', 40));
    $this->recorder->record(new ToolInvoked('inv-1', 't2', $this->agent, $tool, [], 'ok', 60));
    $this->recorder->record(new ToolFailed('inv-1', 't3', $this->agent, $tool, [], new RuntimeException('boom'), 10));
    Pulse::ingest();

    Livewire::withoutLazyLoading()->test(AiActivityCard::class, ['show' => 'tools'])->assertSeeInOrder(['look_up', '2', '50 ms', '60 ms', '1']);
});

it('shows Pulse cards again from their cache, as a shared cache store keeps them', function (): void {
    Pulse::record('exception', json_encode([RuntimeException::class, 'app/Example.php:12']), now()->getTimestamp())->max()->count();
    $this->recorder->record(pulseStep(resolve(AiManager::class)->textProvider('anthropic'), 900, 100, 0));
    Pulse::ingest();

    foreach ([1, 2] as $time) {
        Livewire::withoutLazyLoading()->test(Exceptions::class)->assertSee('RuntimeException');
        Livewire::withoutLazyLoading()->test(AiActivityCard::class)->assertSee('anthropic:claude-x');
    }
});
