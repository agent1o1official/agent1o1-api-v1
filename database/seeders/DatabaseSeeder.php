<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Data\Admin\SetupSyncResult;
use App\Enums\Admin\SetupSyncStatus;
use App\Models\Auth\User;
use App\Services\Admin\Setup\SetupSyncer;
use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database: the setup sync, the same as php artisan setup:catalog:sync, and on a local machine a test user.
     *
     * @throws RuntimeException
     */
    public function run(SetupSyncer $syncer): void
    {
        $failed = array_filter($syncer->sync(), fn (SetupSyncResult $result): bool => $result->status === SetupSyncStatus::Failed);

        if ($failed !== []) {
            throw new RuntimeException('Setup sync failed: '.implode('; ', array_map(fn (SetupSyncResult $result): string => "{$result->dataset} ({$result->message})", $failed)));
        }

        if (app()->isLocal() && User::query()->where('email', 'test@example.com')->doesntExist()) {
            User::factory()->create(['name' => 'Test User', 'email' => 'test@example.com']);
        }
    }
}
