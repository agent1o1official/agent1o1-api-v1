<?php

declare(strict_types=1);

namespace App\Ai\Tools\Workflows;

use App\Services\Workflows\Diagnostics\DryRunner;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;
use Override;

/** Simulate the draft without calling any external service. */
final class DryRunWorkflowTool extends BuilderTool
{
    /** Get the tool's name. */
    #[Override]
    public function name(): string
    {
        return 'dry_run_workflow';
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return "Simulate the draft end to end without calling any external service. Returns the order nodes would run in, each node's resolved config, 'warnings' for templates that point at data nothing provides, and 'unverified' references into nodes whose output shape isn't known yet. Use this to check your wiring before telling the user it works.";
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        return $this->answer(fn (): string => $this->json(resolve(DryRunner::class)->run($this->session->currentGraph(), $this->objectArgument($request, 'sample_input_json'), $this->session->workspace)));
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['sample_input_json' => $schema->string()->description('Example run input as a JSON object string, e.g. {"email":"a@b.com"}.')];
    }
}
