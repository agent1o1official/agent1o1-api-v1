<?php

declare(strict_types=1);

use App\Models\Admin\Forecast;
use App\Models\Ai\AiCallEvent;
use App\Models\Billing\ReferralVisit;
use App\Models\Channels\ChannelMessage;
use App\Models\Notifications\InboxNotification;
use App\Models\Notifications\MailDelivery;
use App\Models\Notifications\NotificationDelivery;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Inspire Command
|--------------------------------------------------------------------------
|
| Displays an inspiring quote, as in a fresh Laravel install.
|
*/

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Tokens and Data Exports
|--------------------------------------------------------------------------
|
| Purges expired Passport tokens and removes expired data exports.
|
*/

Schedule::command('passport:purge')->daily()->onOneServer()->withoutOverlapping();
Schedule::command('data-exports:expire')->hourly()->onOneServer()->withoutOverlapping(120);

/*
|--------------------------------------------------------------------------
| Billing
|--------------------------------------------------------------------------
|
| Bills accrued overage, ends expired plan grants and trials, reminds
| workspaces whose plan is ending, expires credits and checks margins.
|
*/

Schedule::command('billing:bill-overage')->dailyAt('03:00')->onOneServer()->withoutOverlapping();
Schedule::command('billing:expire-plan-grants')->everyFifteenMinutes()->onOneServer()->withoutOverlapping(30);
Schedule::command('billing:sync-ended-trials')->hourly()->onOneServer()->withoutOverlapping(120);
Schedule::command('billing:remind-ending')->hourly()->onOneServer()->withoutOverlapping(120);
Schedule::command('billing:margin-check')->dailyAt('05:15')->onOneServer()->withoutOverlapping();
Schedule::command('credits:expire')->hourly()->onOneServer()->withoutOverlapping(120);

/*
|--------------------------------------------------------------------------
| Referrals
|--------------------------------------------------------------------------
|
| Moves referrals on and gives the rewards that are due.
|
*/

Schedule::command('referrals:advance')->everyTenMinutes()->onOneServer()->withoutOverlapping(30);

/*
|--------------------------------------------------------------------------
| Connections and Provider Keys
|--------------------------------------------------------------------------
|
| Checks connected accounts and workspace AI keys, and refreshes OAuth
| tokens before they expire.
|
*/

Schedule::command('connectors:check')->hourly()->onOneServer()->withoutOverlapping(120);
Schedule::command('connectors:refresh-expiring')->everyFiveMinutes()->onOneServer()->withoutOverlapping(30);
Schedule::command('ai-credentials:check')->hourly()->onOneServer()->withoutOverlapping(120);
Schedule::command('ai-credentials:refresh-tokens')->everyFiveMinutes()->onOneServer()->withoutOverlapping(30);

/*
|--------------------------------------------------------------------------
| Knowledge and Skill Sources
|--------------------------------------------------------------------------
|
| Keeps knowledge-base sources and skill repositories in sync.
|
*/

Schedule::command('knowledge:sync-sources')->everyFifteenMinutes()->onOneServer()->withoutOverlapping(30);
Schedule::command('skills:sync-sources')->everyFifteenMinutes()->onOneServer()->withoutOverlapping(30);

/*
|--------------------------------------------------------------------------
| Notifications and Onboarding
|--------------------------------------------------------------------------
|
| Sends the daily notification summaries and onboarding reminders.
|
*/

Schedule::command('notifications:send-summaries')->dailyAt(config()->string('notifications.digest.send_at'))->onOneServer()->withoutOverlapping();
Schedule::command('onboarding:remind')->hourly()->onOneServer()->withoutOverlapping(120);

/*
|--------------------------------------------------------------------------
| Usage and Housekeeping
|--------------------------------------------------------------------------
|
| Rolls up AI usage, prunes old records and snapshots Horizon metrics.
|
*/

Schedule::command('ai-usage:rollup')->hourlyAt(5)->onOneServer()->withoutOverlapping(120);
Schedule::command('model:prune', ['--model' => [AiCallEvent::class, InboxNotification::class, NotificationDelivery::class, MailDelivery::class, ChannelMessage::class, ReferralVisit::class, Forecast::class]])->daily()->onOneServer()->withoutOverlapping();
Schedule::command('horizon:snapshot')->everyFiveMinutes()->onOneServer()->withoutOverlapping(30);

/*
|--------------------------------------------------------------------------
| Artifacts
|--------------------------------------------------------------------------
|
| Removes deleted work for good, while a retention period is set.
|
*/

Schedule::command('artifacts:prune')->dailyAt('04:10')->onOneServer()->withoutOverlapping()->when(fn (): bool => config()->integer('artifacts.retention_days') > 0);

/*
|--------------------------------------------------------------------------
| Approvals
|--------------------------------------------------------------------------
|
| Expires approvals nobody decided in time.
|
*/

Schedule::command('approvals:expire')->everyMinute()->onOneServer()->withoutOverlapping(10);

/*
|--------------------------------------------------------------------------
| Triggers
|--------------------------------------------------------------------------
|
| Fires due schedules, retries stuck events, renews push watches and
| removes the ones no trigger uses, flushes held batches and prunes old
| events.
|
*/

Schedule::command('triggers:run-due')->everyMinute()->onOneServer()->withoutOverlapping(10);
Schedule::command('triggers:retry-stuck')->everyFiveMinutes()->onOneServer()->withoutOverlapping(30);
Schedule::command('triggers:renew-watches')->everyTenMinutes()->onOneServer()->withoutOverlapping(30);
Schedule::command('triggers:collect-watches')->hourly()->onOneServer()->withoutOverlapping(120);
Schedule::command('triggers:flush-batches')->everyMinute()->onOneServer()->withoutOverlapping(10);
Schedule::command('triggers:prune-events')->dailyAt('03:30')->onOneServer()->withoutOverlapping();

/*
|--------------------------------------------------------------------------
| Workflows
|--------------------------------------------------------------------------
|
| Expires waits, fails stuck steps and archives idle builder sessions.
|
*/

Schedule::command('workflows:expire-waits')->everyMinute()->onOneServer()->withoutOverlapping(10);
Schedule::command('workflows:fail-stuck-steps')->everyFiveMinutes()->onOneServer()->withoutOverlapping(30);
Schedule::command('workflows:archive-idle-builder-sessions')->daily()->onOneServer()->withoutOverlapping();

/*
|--------------------------------------------------------------------------
| Agents and Runtime
|--------------------------------------------------------------------------
|
| Runs due agent reflections, and fails eval cases, reviews and runtime
| turns that stopped without finishing.
|
*/

Schedule::command('agents:run-due-reflections')->everyFifteenMinutes()->onOneServer()->withoutOverlapping(30);
Schedule::command('agents:fail-stuck-work')->everyFiveMinutes()->onOneServer()->withoutOverlapping(30);
Schedule::command('runtime:fail-stale-turns')->everyFiveMinutes()->onOneServer()->withoutOverlapping(30);

/*
|--------------------------------------------------------------------------
| Orb
|--------------------------------------------------------------------------
|
| Prepares upcoming meetings, checks watched email threads for replies,
| forgets expired private chats and sorts inboxes.
|
*/

Schedule::command('orb:prepare-meetings')->everyFiveMinutes()->onOneServer()->withoutOverlapping(30);
Schedule::command('orb:check-reply-watches')->everyFifteenMinutes()->onOneServer()->withoutOverlapping(30);
Schedule::command('orb:forget-private-chats')->hourly()->onOneServer()->withoutOverlapping(120);
Schedule::command('orb:sort-inboxes')->everyFiveMinutes()->onOneServer()->withoutOverlapping(30);

/*
|--------------------------------------------------------------------------
| Super Admin
|--------------------------------------------------------------------------
|
| Snapshots, alerts, backups, digests and growth jobs for the Super Admin
| panel. Several only run while the panel or backups are switched on.
|
*/

Schedule::command('super-admin:audit-verify')->dailyAt('03:30')->onOneServer()->withoutOverlapping()->when(fn (): bool => config()->boolean('super_admin.enabled'));
Schedule::command('super-admin:revenue-snapshot')->dailyAt('23:55')->onOneServer()->withoutOverlapping()->when(fn (): bool => config()->boolean('super_admin.enabled'));
Schedule::command('super-admin:record-forecasts')->dailyAt('00:20')->onOneServer()->withoutOverlapping();
Schedule::command('super-admin:health-snapshot')->everyFiveMinutes()->onOneServer()->withoutOverlapping(30)->when(fn (): bool => config()->boolean('super_admin.enabled'));
Schedule::command('super-admin:alerts-evaluate')->everyMinute()->onOneServer()->withoutOverlapping(10)->when(fn (): bool => config()->boolean('super_admin.enabled'));
Schedule::command('super-admin:backup')->dailyAt(config()->string('backups.nightly_at'))->onOneServer()->withoutOverlapping()->when(fn (): bool => config()->boolean('backups.enabled'));
Schedule::command('super-admin:backup')->hourlyAt(15)->onOneServer()->withoutOverlapping(120)->when(fn (): bool => config()->boolean('backups.enabled') && config()->boolean('backups.hourly'));
Schedule::command('super-admin:growth-due')->everyMinute()->onOneServer()->withoutOverlapping(10);
Schedule::command('super-admin:watch-channels')->everyMinute()->onOneServer()->withoutOverlapping(10);
Schedule::command('super-admin:recommend')->hourlyAt(35)->onOneServer()->withoutOverlapping(120);
Schedule::command('super-admin:alerts-prune')->dailyAt('04:30')->onOneServer()->withoutOverlapping()->when(fn (): bool => config()->boolean('super_admin.enabled'));
Schedule::command('super-admin:alerts-digest')->dailyAt('07:30')->onOneServer()->withoutOverlapping()->when(fn (): bool => config()->boolean('super_admin.enabled'));
Schedule::command('super-admin:operations-digest')->dailyAt(config()->string('super_admin.operations_digest_at'))->onOneServer()->withoutOverlapping()->when(fn (): bool => config()->boolean('super_admin.enabled'));
Schedule::command('super-admin:referrals-digest')->dailyAt('08:00')->onOneServer()->withoutOverlapping();
Schedule::command('super-admin:experiments-guard')->hourly()->onOneServer()->withoutOverlapping(120)->when(fn (): bool => config()->boolean('super_admin.enabled'));
Schedule::command('super-admin:weekly-briefing')->weeklyOn(1, '08:00')->onOneServer()->withoutOverlapping()->when(fn (): bool => config()->boolean('super_admin.enabled'));

/*
|--------------------------------------------------------------------------
| AI Models
|--------------------------------------------------------------------------
|
| Discovers new models from provider lists, retires models past their
| date, syncs prices and sends the weekly discovery digest.
|
*/

Schedule::command('models:discover', ['--trigger' => 'schedule'])->dailyAt(config()->string('model_discovery.schedule_at'))->onOneServer()->withoutOverlapping()->when(fn (): bool => config()->boolean('model_discovery.enabled') && config()->boolean('super_admin.enabled'));
Schedule::command('models:retire-due')->dailyAt('03:50')->onOneServer()->withoutOverlapping();
Schedule::command('models:sync-prices')->dailyAt('03:40')->onOneServer()->withoutOverlapping()->when(fn (): bool => config()->boolean('model_operations.price_sync.enabled'));
Schedule::command('models:discovery-digest')->weeklyOn(1, '07:40')->onOneServer()->withoutOverlapping()->when(fn (): bool => config()->boolean('model_discovery.enabled') && config()->boolean('super_admin.enabled'));

/*
|--------------------------------------------------------------------------
| Scheduler Heartbeat
|--------------------------------------------------------------------------
|
| Pings Healthchecks.io every minute while a URL is set, so a stopped
| scheduler raises an alarm.
|
*/

Schedule::call(fn (): null => null)->name('scheduler-heartbeat')->everyMinute()->onOneServer()->when(fn (): bool => filled(config('services.healthchecks.scheduler_url')))->pingOnSuccess(Cast::string(config('services.healthchecks.scheduler_url')));
