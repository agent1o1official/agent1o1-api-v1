<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Notifications\ChangelogEntry;
use Illuminate\Database\Seeder;

/**
 * Seed a few published sample changelog entries for a local or staging machine; production starts with an empty changelog, so DatabaseSeeder never calls it.
 */
class ChangelogEntrySeeder extends Seeder
{
    /**
     * Seed the entries, matched by slug so running it twice adds nothing.
     */
    public function run(): void
    {
        $entries = [
            [
                'slug' => 'welcome-to-the-changelog',
                'title' => 'Welcome to the changelog',
                'summary' => 'Every new feature, improvement and fix now has a home. Follow along here or by RSS.',
                'body' => "From now on, release notes live here.\n\n### What you will find\n\n- New features and improvements, as they ship\n- Fixes worth knowing about\n- Heads-up on anything that changes how you work\n\nYou can filter by category or area, and subscribe with the RSS feed.",
                'category' => 'feature',
                'areas' => ['workspace'],
                'is_major' => true,
                'is_pinned' => true,
                'published_at' => now()->subDays(1),
            ],
            [
                'slug' => 'faster-playbook-runs',
                'title' => 'Faster playbook runs',
                'summary' => 'Runs now start sooner and finish quicker, especially for playbooks with many steps.',
                'body' => "### Improved\n\n- Runs start up to 40% sooner\n- Long playbooks keep their place in the queue under load",
                'category' => 'improvement',
                'areas' => ['workflows'],
                'published_at' => now()->subDays(6),
            ],
            [
                'slug' => 'billing-page-fixes',
                'title' => 'Billing page fixes',
                'summary' => 'Invoices now load reliably, and the usage chart shows the right billing period.',
                'body' => "### Fixed\n\n- Invoices sometimes failed to load on slow connections\n- The usage chart showed the previous period after a plan change",
                'category' => 'fix',
                'areas' => ['billing'],
                'published_at' => now()->subDays(12),
            ],
        ];

        foreach ($entries as $entry) {
            ChangelogEntry::query()->firstOrCreate(['slug' => $entry['slug']], [...$entry, 'visibility' => 'public', 'status' => 'published']);
        }
    }
}
