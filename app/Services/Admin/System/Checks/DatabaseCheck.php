<?php

declare(strict_types=1);

namespace App\Services\Admin\System\Checks;

use App\Contracts\Admin\HealthCheck;
use Illuminate\Support\Facades\DB;

/** Check the database answers. */
final readonly class DatabaseCheck implements HealthCheck
{
    /** Get the check's name. */
    public function name(): string
    {
        return 'database';
    }

    /**
     * Probe.
     *
     * @return array{status: string, message: string, details?: array<string, mixed>}
     */
    public function run(): array
    {
        DB::select('select 1');

        return ['status' => self::HEALTHY, 'message' => 'The database answers.', 'details' => ['driver' => DB::connection()->getDriverName()]];
    }
}
