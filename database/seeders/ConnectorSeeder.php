<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Integrations\Connector;
use Illuminate\Database\Seeder;

/** Create the app catalogue from connectors.php. */
class ConnectorSeeder extends Seeder
{
    /**
     * Create each app that doesn't exist yet; apps already there are left alone, so admin edits survive.
     */
    public function run(): void
    {
        /** @var list<array<string, mixed>> $connectors */
        $connectors = require __DIR__.'/connectors.php';

        foreach ($connectors as $connector) {
            Connector::query()->firstOrCreate(['key' => $connector['key']], $connector);
        }
    }
}
