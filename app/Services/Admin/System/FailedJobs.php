<?php

declare(strict_types=1);

namespace App\Services\Admin\System;

use App\Exceptions\Admin\AdminRefused;
use App\Models\Admin\SuperAdmin;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Integrations\Nodes\Cast;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Look at, retry and forget failed jobs; secrets in payloads are hidden before they are shown. */
final readonly class FailedJobs
{
    public function __construct(private AdminAudit $audit) {}

    /** Count them. */
    public function count(): int
    {
        return DB::table('failed_jobs')->count();
    }

    /**
     * Get a page, newest first, by queue or text in the error.
     *
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function paginate(?string $queue, ?string $search, int $perPage): LengthAwarePaginator
    {
        $page = DB::table('failed_jobs')
            ->when($queue !== null, fn (Builder $query): Builder => $query->where('queue', $queue))
            ->when($search !== null, fn (Builder $query): Builder => $query->where('exception', 'like', '%'.str_replace(['%', '_'], '', (string) $search).'%'))
            ->latest('failed_at')->paginate($perPage);

        return $page->through(fn (mixed $row): array => $this->summary(is_object($row) ? $row : (object) []));
    }

    /**
     * Get one with its payload, secrets hidden.
     *
     * @return ?array<string, mixed>
     */
    public function find(string $uuid): ?array
    {
        $row = DB::table('failed_jobs')->where('uuid', $uuid)->first();

        if ($row === null) {
            return null;
        }

        return [...$this->summary($row), 'exception' => Cast::string($row->exception ?? ''), 'payload' => $this->redact(Cast::array(json_decode(Cast::string($row->payload ?? ''), true)))];
    }

    /**
     * Put one back on its queue.
     *
     * @throws AdminRefused
     */
    public function retry(SuperAdmin $actor, string $uuid, string $reason): void
    {
        if (! DB::table('failed_jobs')->where('uuid', $uuid)->exists()) {
            throw new AdminRefused('No failed job with that id.', 404);
        }

        Artisan::call('queue:retry', ['id' => [$uuid]]);
        $this->audit->record($actor, 'system.failed_job.retried', after: ['uuid' => $uuid], reason: $reason);
    }

    /**
     * Put many back on their queues, up to the bulk limit, getting how many: by queue, job class, when they failed and text in the error.
     *
     * @param  array{job?: ?string, from?: ?CarbonInterface, to?: ?CarbonInterface, search?: ?string}  $filters
     */
    public function retryAll(SuperAdmin $actor, ?string $queue, string $reason, array $filters = []): int
    {
        $job = $filters['job'] ?? null;
        $search = $filters['search'] ?? null;
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;
        $ids = [];
        $rows = DB::table('failed_jobs')
            ->when($queue !== null, fn (Builder $query): Builder => $query->where('queue', $queue))
            ->when($from !== null, fn (Builder $query): Builder => $query->where('failed_at', '>=', $from))
            ->when($to !== null, fn (Builder $query): Builder => $query->where('failed_at', '<=', $to))
            ->when($search !== null, fn (Builder $query): Builder => $query->where('exception', 'like', '%'.str_replace(['%', '_'], '', (string) $search).'%'))
            ->oldest('failed_at')->cursor();

        foreach ($rows as $row) {
            $name = Cast::string(Cast::array(json_decode(Cast::string($row->payload ?? ''), true))['displayName'] ?? '');

            if ($job === null || $job === $name || $job === class_basename($name)) {
                $ids[] = Cast::string($row->uuid ?? '');
            }

            if (count($ids) >= config()->integer('super_admin_health.bulk_retry_limit')) {
                break;
            }
        }

        if ($ids !== []) {
            Artisan::call('queue:retry', ['id' => $ids]);
        }

        $this->audit->record($actor, 'system.failed_jobs.retried', after: ['queue' => $queue, 'job' => $job, 'search' => $search, 'count' => count($ids)], reason: $reason);

        return count($ids);
    }

    /** Forget one. */
    public function forget(SuperAdmin $actor, string $uuid, string $reason): void
    {
        DB::table('failed_jobs')->where('uuid', $uuid)->delete();
        $this->audit->record($actor, 'system.failed_job.forgotten', after: ['uuid' => $uuid], reason: $reason);
    }

    /**
     * Summarise a row for a list.
     *
     * @return array<string, mixed>
     */
    private function summary(object $row): array
    {
        $payload = Cast::array(json_decode(Cast::string($row->payload ?? ''), true));

        return [
            'uuid' => Cast::string($row->uuid ?? ''),
            'connection' => Cast::string($row->connection ?? ''),
            'queue' => Cast::string($row->queue ?? ''),
            'job' => Cast::string($payload['displayName'] ?? 'unknown'),
            'error' => Str::limit(Str::before(Cast::string($row->exception ?? ''), "\n"), 300),
            'failed_at' => Cast::string($row->failed_at ?? ''),
        ];
    }

    /**
     * Hide the values of secret-looking keys, at every depth.
     *
     * @param  array<mixed>  $data
     *
     * @return array<mixed>
     */
    private function redact(array $data): array
    {
        $keys = Cast::strings(config()->array('super_admin_health.redact_keys'));

        foreach ($data as $key => $value) {
            if (is_string($key) && Str::contains(strtolower($key), $keys)) {
                $data[$key] = '[hidden]';
            } elseif (is_array($value)) {
                $data[$key] = $this->redact($value);
            }
        }

        return $data;
    }

    /**
     * Count failures by queue and by job over the last hours.
     *
     * @return array{hours: int, total: int, queues: array<string, int>, jobs: array<string, int>}
     */
    public function summarise(int $hours): array
    {
        $queues = [];
        $jobs = [];

        foreach (DB::table('failed_jobs')->where('failed_at', '>=', now()->subHours($hours))->get(['queue', 'payload']) as $row) {
            $queue = Cast::string($row->queue ?? '');
            $job = Cast::string(Cast::array(json_decode(Cast::string($row->payload ?? ''), true))['displayName'] ?? 'unknown');
            $queues[$queue] = ($queues[$queue] ?? 0) + 1;
            $jobs[$job] = ($jobs[$job] ?? 0) + 1;
        }

        arsort($jobs);

        return ['hours' => $hours, 'total' => array_sum($queues), 'queues' => $queues, 'jobs' => $jobs];
    }

    /** Forget failed jobs, on one queue or older than some hours when given, getting how many. */
    public function flush(SuperAdmin $actor, ?string $queue, ?int $olderThanHours, string $reason): int
    {
        $deleted = DB::table('failed_jobs')
            ->when($queue !== null, fn (Builder $query): Builder => $query->where('queue', $queue))
            ->when($olderThanHours !== null, fn (Builder $query): Builder => $query->where('failed_at', '<', now()->subHours((int) $olderThanHours)))
            ->delete();
        $this->audit->record($actor, 'system.failed_jobs.flushed', after: ['queue' => $queue, 'older_than_hours' => $olderThanHours, 'count' => $deleted], reason: $reason);

        return $deleted;
    }
}
