<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Revenue;

use App\Http\Requests\Admin\AdminRequest;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Admin\Revenue\RevenueMetrics;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Download the subscription ledger as CSV. */
final readonly class RevenueExportController
{
    public function __construct(private RevenueMetrics $metrics, private AdminAudit $audit) {}

    /** Download it; the export is audited. */
    public function index(AdminRequest $request): StreamedResponse
    {
        $lines = $this->metrics->export();
        $this->audit->record($request->admin(), 'revenue.exported', after: ['rows' => count($lines) - 1]);

        return response()->streamDownload(function () use ($lines): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            foreach ($lines as $line) {
                fputcsv($out, $line, escape: '');
            }

            fclose($out);
        }, 'revenue-'.now()->toDateString().'.csv', ['Content-Type' => 'text/csv']);
    }
}
