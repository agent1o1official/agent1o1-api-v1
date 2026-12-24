<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

/**
 * Get every setting name the app or a package it runs reads from the environment.
 *
 * @return list<string>
 */
function settingsTheAppReads(): array
{
    $folders = ['config', 'app', 'bootstrap', 'routes', 'vendor/laravel/framework/config', 'vendor/laravel/framework/src', 'vendor/laravel/reverb/config', 'vendor/laravel/horizon/config', 'vendor/laravel/passport/config', 'vendor/laravel/pulse/config', 'vendor/laravel/ai/config'];
    $names = [];

    foreach ($folders as $folder) {
        foreach (File::allFiles(base_path($folder)) as $file) {
            if ($file->getExtension() === 'php' && preg_match_all("/env\\(\\s*['\"]([A-Z0-9_]+)['\"]/", $file->getContents(), $found) > 0) {
                array_push($names, ...$found[1]);
            }
        }
    }

    return array_values(array_unique($names));
}

it('lists in each settings template only what the app reads, and every key it needs', function (string $template): void {
    preg_match_all('/^#? ?([A-Z][A-Z0-9_]+)=/m', (string) file_get_contents(base_path($template)), $found);
    $listed = array_unique($found[1]);
    $container = ['AUTORUN_ENABLED', 'PHP_OPCACHE_ENABLE', 'SSL_MODE', 'PHP_CLI_SERVER_WORKERS'];

    expect(array_values(array_diff($listed, settingsTheAppReads(), $container)))->toBe([])
        ->and(array_values(array_diff([
            'APP_KEY', 'DB_PASSWORD', 'REDIS_PASSWORD', 'REVERB_APP_SECRET', 'XKIRO_API_KEY', 'ANTHROPIC_API_KEY', 'OPENAI_API_KEY', 'TAVILY_API_KEY',
            'STRIPE_SECRET', 'STRIPE_WEBHOOK_SECRET', 'RAZORPAY_KEY_SECRET', 'RAZORPAY_WEBHOOK_SECRET', 'CHANNELS_SLACK_SIGNING_SECRET', 'CHANNELS_DISCORD_PUBLIC_KEY',
            'CHANNELS_TEAMS_APP_PASSWORD', 'CHANNELS_APNS_PRIVATE_KEY', 'CHAT_PAGE_TURNSTILE_SECRET', 'SENTRY_LARAVEL_DSN', 'POSTHOG_PROJECT_TOKEN',
            'ADMIN_ALERT_DISCORD_WEBHOOK', 'ADMIN_ALERT_WEBHOOK_SECRET', 'HEALTHCHECKS_SCHEDULER_URL', 'BACKUP_ARCHIVE_PASSWORD', 'TRUSTED_PROXIES',
        ], $listed)))->toBe([]);
})->with(['.env.example', '.env.example.prod']);
