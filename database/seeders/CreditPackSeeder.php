<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Billing\CreditPackDefinition;
use Illuminate\Database\Seeder;

/** Create the credit packs on sale: 1,000, 5,000 and 20,000 credits. */
class CreditPackSeeder extends Seeder
{
    /**
     * Create each pack that doesn't exist yet; packs already there are left alone, so admin edits survive.
     */
    public function run(): void
    {
        $packs = [
            ['key' => 'small', 'label' => '1,000 credits', 'credits' => 1000, 'price_cents' => 900],
            ['key' => 'medium', 'label' => '5,000 credits', 'credits' => 5000, 'price_cents' => 3900],
            ['key' => 'large', 'label' => '20,000 credits', 'credits' => 20000, 'price_cents' => 12900],
        ];

        foreach ($packs as $sortOrder => $pack) {
            CreditPackDefinition::query()->firstOrCreate(['key' => $pack['key']], [...$pack, 'sort_order' => $sortOrder]);
        }
    }
}
