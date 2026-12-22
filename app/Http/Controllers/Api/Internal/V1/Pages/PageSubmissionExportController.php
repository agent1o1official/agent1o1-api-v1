<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Pages;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Models\Pages\Page;
use App\Models\Pages\PageSubmission;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Pages\PageInsights;
use App\Services\Pages\PageSchema;
use App\Services\Workflows\WorkflowInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Every submission of a page as a CSV file: when, how it ended, who, the version, the inputs and the outputs the page shows. */
final class PageSubmissionExportController extends Controller
{
    /** Download it. */
    public function index(Request $request, Workspace $workspace, Page $page, PageInsights $insights, WorkflowInterface $interface): StreamedResponse
    {
        Gate::authorize('perform', [$workspace, Permission::PageManage]);
        abort_if($page->workspace_id !== $workspace->id, 404);

        $fields = $page->workflow instanceof Workflow ? $interface->describe($page->workflow)['fields'] : [];
        $outputs = array_values(array_unique(array_merge(...array_map(PageSchema::shownOutputs(...), array_filter([$page->published_content, $page->published_variant_content, $page->content])))));
        $query = $insights->submissions($page, ['include_tests' => $request->boolean('include_tests', true)])->with(['user', 'run']);
        $name = Str::slug($page->name) ?: 'page';

        return response()->streamDownload(function () use ($query, $fields, $outputs): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fputcsv($out, array_map($this->cell(...), ['Submitted at', 'Status', 'Person', 'Version', 'Test run', 'Run time (s)', ...array_map(fn (array $field): string => $field['label'] !== '' ? $field['label'] : $field['key'], $fields), ...$outputs]), escape: '');

            foreach ($query->lazy(500) as $submission) {
                // No escape character: with one, a quote after a backslash is left single and the rest of the value becomes new cells.
                fputcsv($out, $this->row($submission, $fields, $outputs), escape: '');
            }

            fclose($out);
        }, "{$name}-submissions-".now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Get one submission as a row.
     *
     * @param  list<array{key: string, label: string}>  $fields
     * @param  list<string>  $outputs
     *
     * @return list<string>
     */
    private function row(PageSubmission $submission, array $fields, array $outputs): array
    {
        $run = $submission->run;
        $input = $submission->input ?? $run->input ?? [];
        $output = $run->output ?? [];

        return [
            $submission->created_at?->toIso8601String() ?? '',
            $run->status->value ?? 'failed',
            $this->cell($submission->user->name ?? 'Visitor'),
            strtoupper($submission->variant),
            $submission->is_test ? 'yes' : 'no',
            $run?->started_at !== null && $run->finished_at !== null ? (string) (int) $run->started_at->diffInSeconds($run->finished_at) : '',
            ...array_map(fn (array $field): string => $this->cell($input[$field['key']] ?? null), $fields),
            ...array_map(fn (string $name): string => $this->cell($output[$name] ?? null), $outputs),
        ];
    }

    /** Write a value into a cell, guarding against spreadsheet formulas. */
    private function cell(mixed $value): string
    {
        $text = is_scalar($value) || $value === null ? Cast::string($value) : (json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '');

        return preg_match('/^[=+\-@\t\r]/', $text) === 1 ? "'{$text}" : $text;
    }
}
