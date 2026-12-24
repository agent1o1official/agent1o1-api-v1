<?php

declare(strict_types=1);

namespace App\Services\Admin\System\Checks;

use App\Contracts\Admin\HealthCheck;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Check files can be written to and read from the default disk. */
final readonly class StorageCheck implements HealthCheck
{
    /** Get the check's name. */
    public function name(): string
    {
        return 'storage';
    }

    /**
     * Probe.
     *
     * @return array{status: string, message: string, details?: array<string, mixed>}
     */
    public function run(): array
    {
        $path = 'health-checks/'.Str::random(12).'.txt';
        $disk = Storage::disk();
        $disk->put($path, 'ok');
        $ok = $disk->get($path) === 'ok';
        $disk->delete($path);

        return $ok ? ['status' => self::HEALTHY, 'message' => 'Files can be written and read.', 'details' => ['disk' => config()->string('filesystems.default')]] : ['status' => self::DOWN, 'message' => 'A file written could not be read back.'];
    }
}
