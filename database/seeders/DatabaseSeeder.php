<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Auth\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([PlanSeeder::class, CreditPackSeeder::class, ConnectorSeeder::class, NodeCategorySeeder::class, ModelCatalogSeeder::class, ModelPriceSeeder::class, TemplateSeeder::class]);

        if (app()->isLocal() && User::query()->where('email', 'test@example.com')->doesntExist()) {
            User::factory()->create(['name' => 'Test User', 'email' => 'test@example.com']);
        }
    }
}
