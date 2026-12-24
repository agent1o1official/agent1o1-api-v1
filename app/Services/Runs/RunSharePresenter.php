<?php

declare(strict_types=1);

namespace App\Services\Runs;

use App\Enums\Runs\RunStatus;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Models\Runs\RunShare;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;
use Throwable;

/**
 * Build what a visitor to a run's public link sees, and nothing more.
 *
 * Only what the link was set to show goes out, and steps only by name, status and time.
 * Files are described, never sent; long or deep values are cut; error messages are never shown.
 *
 * @phpstan-type PublicStep array{name: string, type: string, status: string, duration_ms: ?int}
 * @phpstan-type PublicRun array{kind: string, title: string, workspace_name: string, status: string, finished: bool, started_at: ?string, finished_at: ?string, duration_ms: ?int, input: mixed, output: mixed, output_truncated: bool, steps: ?list<PublicStep>, shows: array{input: bool, output: bool, steps: bool}, branding: array{show: bool, url: ?string}}
 */
final readonly class RunSharePresenter
{
    public const int MAX_STRING_LENGTH = 20000;

    public const int MAX_DEPTH = 8;

    public const int MAX_ITEMS = 500;

    public const int MAX_JSON_BYTES = 200000;

    public const int MAX_STEPS = 200;

    public const string SIGNUP_PATH = '/signup';

    public function __construct(private NodeRegistry $nodes, private RunShares $shares, private RunOwners $owners) {}

    /**
     * Present the run as the link shows it.
     *
     * @return PublicRun
     */
    public function present(RunShare $share): array
    {
        $run = $share->run;
        $isAgent = $run->runnable_type === Run::AGENT_RUNNABLE;

        [$output, $outputTruncated] = $share->show_output && $run->status === RunStatus::Completed
            ? $this->bounded($isAgent ? ($run->output['reply'] ?? null) : $run->output)
            : [null, false];

        [$input] = $share->show_input
            ? $this->bounded($isAgent ? ($run->input['question'] ?? null) : $run->input)
            : [null];

        return [
            'kind' => $isAgent ? 'agent' : 'workflow',
            'title' => $this->title($run),
            'workspace_name' => $run->workspace->name,
            'status' => $this->publicStatus($run->status),
            'finished' => $run->status->isTerminal(),
            'started_at' => $run->started_at?->toIso8601String(),
            'finished_at' => $run->finished_at?->toIso8601String(),
            'duration_ms' => $run->durationMs(),
            'input' => $input,
            'output' => $output,
            'output_truncated' => $outputTruncated,
            'steps' => $share->show_steps && ! $isAgent ? $this->steps($run) : null,
            'shows' => ['input' => $share->show_input, 'output' => $share->show_output, 'steps' => $share->show_steps && ! $isAgent],
            'branding' => $this->branding($share),
        ];
    }

    /**
     * Describe the link for its preview card, never showing the result.
     *
     * @return array{title: string, description: string, site_name: string, noindex: bool}
     */
    public function meta(RunShare $share): array
    {
        $run = $share->run;
        $workspace = $run->workspace->name;
        $title = $this->title($run);

        return [
            'title' => $title,
            'description' => $run->runnable_type === Run::AGENT_RUNNABLE
                ? "What {$title} did for {$workspace}. Open the link to see the result."
                : "A workflow run shared by {$workspace}. Open the link to see the result.",
            'site_name' => $workspace,
            'noindex' => true,
        ];
    }

    /** Get the name of what ran, once its model is known. */
    private function title(Run $run): string
    {
        if ($run->runnable_type === Run::AGENT_RUNNABLE) {
            return $this->owners->of([$run])[$run->id]['agent']['name'] ?? 'Agent reply';
        }

        $runnable = Relation::getMorphedModel($run->runnable_type) !== null ? $run->runnable : null;
        $name = $runnable?->getAttribute('name');

        return is_string($name) && $name !== '' ? $name : 'Workflow run';
    }

    /** Get the status a visitor sees; waiting on an approval or callback reads as running. */
    private function publicStatus(RunStatus $status): string
    {
        return match ($status) {
            RunStatus::Completed, RunStatus::Failed, RunStatus::Cancelled, RunStatus::Pending => $status->value,
            default => 'running',
        };
    }

    /**
     * Get the steps by name, status and time.
     *
     * @return list<PublicStep>
     */
    private function steps(Run $run): array
    {
        return array_values($run->nodeRuns()->oldest()
            ->orderBy('id')
            ->limit(self::MAX_STEPS)
            ->get(['id', 'key', 'type', 'status', 'started_at', 'finished_at'])
            ->map(fn (NodeRun $nodeRun): array => [
                'name' => $this->stepName($nodeRun),
                'type' => $nodeRun->type,
                'status' => $nodeRun->status->value,
                'duration_ms' => $nodeRun->durationMs(),
            ])
            ->all());
    }

    /** Get a step's node name, or its key when the type is unknown. */
    private function stepName(NodeRun $nodeRun): string
    {
        try {
            if ($this->nodes->has($nodeRun->type)) {
                return $this->nodes->resolve($nodeRun->type)->name();
            }
        } catch (Throwable) {
        }

        return Str::headline($nodeRun->key);
    }

    /**
     * Make a value safe to send, and say whether anything was cut.
     *
     * @return array{0: mixed, 1: bool}
     */
    private function bounded(mixed $value): array
    {
        $truncated = false;
        $clean = $this->clean($value, 0, $truncated);
        $json = json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

        if ($json === false || strlen($json) > self::MAX_JSON_BYTES) {
            return ['This result is too large to show here.', true];
        }

        return [$clean, $truncated];
    }

    /** Cut long text, deep nesting and long lists, and describe files instead of sending them. */
    private function clean(mixed $value, int $depth, bool &$truncated): mixed
    {
        if (is_string($value)) {
            if (mb_strlen($value) <= self::MAX_STRING_LENGTH) {
                return $value;
            }

            $truncated = true;

            return mb_substr($value, 0, self::MAX_STRING_LENGTH).'…';
        }

        if (! is_array($value)) {
            return is_scalar($value) ? $value : null;
        }

        if (array_key_exists('content_base64', $value)) {
            return array_filter([
                'file' => true,
                'filename' => is_string($value['filename'] ?? null) ? $value['filename'] : 'file',
                'mime_type' => is_string($value['mime_type'] ?? null) ? $value['mime_type'] : null,
                'size' => is_int($value['size'] ?? null) ? $value['size'] : null,
            ], fn (mixed $item): bool => $item !== null);
        }

        if ($depth >= self::MAX_DEPTH) {
            $truncated = true;

            return '…';
        }

        if (count($value) > self::MAX_ITEMS) {
            $truncated = true;
            $value = array_slice($value, 0, self::MAX_ITEMS, true);
        }

        $cleaned = [];

        foreach ($value as $key => $item) {
            $cleaned[$key] = $this->clean($item, $depth + 1, $truncated);
        }

        return $cleaned;
    }

    /**
     * Get the badge, on unless the link hid it on a plan that may.
     *
     * @return array{show: bool, url: ?string}
     */
    private function branding(RunShare $share): array
    {
        if (! $share->show_branding && $this->shares->canRemoveBranding($share->run)) {
            return ['show' => false, 'url' => null];
        }

        $query = ['utm_source' => 'run_share_badge', 'utm_medium' => 'referral', 'utm_campaign' => 'run_share'];

        return ['show' => true, 'url' => rtrim(config()->string('app.frontend_url'), '/').self::SIGNUP_PATH.'?'.http_build_query($query)];
    }
}
