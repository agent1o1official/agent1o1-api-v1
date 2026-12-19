<?php

declare(strict_types=1);

namespace Database\Seeders;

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
        $syncer->sync();

        if (app()->isLocal() && User::query()->where('email', 'test@example.com')->doesntExist()) {
            User::factory()->create(['name' => 'Test User', 'email' => 'test@example.com']);
        }
    }
}
