<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Models\Discovery;

use App\Models\Admin\ProviderModelImport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An import run and its progress. The per-model results are left out of the
 * list of runs; poll one run to see them.
 *
 * @mixin ProviderModelImport
 */
class ProviderModelImportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'super_admin_id' => $this->super_admin_id,
            'status' => $this->status->value,
            'finished' => $this->status->isFinished(),
            'options' => $this->options,
            'selection' => $this->selection,
            'reason' => $this->reason,
            'total' => $this->total,
            'processed' => $this->processed,
            'created' => $this->created,
            'attached' => $this->attached,
            'skipped' => $this->skipped,
            'failed' => $this->failed,
            'progress' => $this->total > 0 ? round($this->processed / $this->total * 100, 1) : 100.0,
            'results' => $this->when(! $request->routeIs('*.discovery.imports.index'), fn (): array => (array) ($this->results ?? [])),
            'started_at' => $this->started_at,
            'finished_at' => $this->finished_at,
            'created_at' => $this->created_at,
        ];
    }
}
