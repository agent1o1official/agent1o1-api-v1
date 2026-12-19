<?php

declare(strict_types=1);

use App\Exceptions\Billing\InsufficientCredits;
use App\Services\Admin\System\Backups;
use App\Services\Admin\System\CrashReports;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Sentry\Event;
use Sentry\ExceptionDataBag;

uses(RefreshDatabase::class);

it('takes keys and webhook addresses out of crash reports', function (): void {
    config()->set('services.example.secret', 'platform-secret-value-123');
    $event = Event::createEvent();
    $event->setExceptions([new ExceptionDataBag(new RuntimeException('Failed with platform-secret-value-123 and sk-abcdefghijklmnop1234'))]);
    $event->setRequest(['url' => 'https://api.example.test/api/hooks/'.str_repeat('a', 64), 'query_string' => 'token=abc', 'data' => ['password' => 'x'], 'method' => 'POST']);

    $clean = CrashReports::clean($event);

    expect($clean->getExceptions()[0]->getValue())->toBe('Failed with [redacted] and [redacted]')
        ->and($clean->getRequest())->toBe(['url' => 'https://api.example.test/api/hooks/[redacted]', 'method' => 'POST']);
});

it('reports what went wrong, not what was refused on purpose', function (): void {
    $handler = resolve(ExceptionHandler::class);

    expect($handler->shouldReport(new InsufficientCredits(1, 0)))->toBeFalse()
        ->and($handler->shouldReport(new RuntimeException('Broken')))->toBeTrue();
});

it('can keep files in a bucket, with backups in one of their own', function (): void {
    config()->set('filesystems.disks.s3', [...config()->array('filesystems.disks.s3'), 'key' => 'k', 'secret' => 's', 'region' => 'auto', 'bucket' => 'files']);
    config()->set('filesystems.disks.backups', [...config()->array('filesystems.disks.backups'), 'key' => 'k', 'secret' => 's', 'bucket' => 'backups']);

    expect(Storage::disk('s3'))->toBeInstanceOf(AwsS3V3Adapter::class)
        ->and(Storage::disk('backups')->providesTemporaryUrls())->toBeTrue();
});

it('encrypts a backup so openssl alone can open it with the password', function (): void {
    config()->set('backups.password', 'open-sesame');
    $backup = Storage::fake('local')->path('backup');

    $encrypted = new ReflectionMethod(Backups::class, 'encrypt')->invoke(resolve(Backups::class), gzencode('the whole database'));
    file_put_contents("{$backup}.enc", $encrypted);
    $opened = Process::env(['BACKUP_PASSWORD' => 'open-sesame'])->run(['openssl', 'enc', '-d', '-aes-256-cbc', '-pbkdf2', '-iter', '600000', '-md', 'sha256', '-in', "{$backup}.enc", '-out', "{$backup}.gz", '-pass', 'env:BACKUP_PASSWORD']);

    expect($encrypted)->not->toContain('database')
        ->and($opened->successful())->toBeTrue()
        ->and(gzdecode((string) file_get_contents("{$backup}.gz")))->toBe('the whole database');
});

it('keeps every setting in a form production can cache', function (): void {
    foreach (Arr::dot(config()->all()) as $key => $value) {
        expect($value === null || is_scalar($value) || is_array($value))->toBeTrue("The setting {$key} can't be cached.");
    }

    expect(is_callable(config('sentry.before_send')))->toBeTrue();
});

it('backs up every hour only when backups and hourly backups are both on', function (): void {
    $hourly = collect(resolve(Schedule::class)->events())->first(fn (ScheduledEvent $event): bool => str_contains((string) $event->command, 'super-admin:backup') && $event->expression === '15 * * * *');
    config()->set('backups.enabled', true);
    config()->set('backups.hourly', false);

    expect($hourly?->filtersPass(app()))->toBeFalse();

    config()->set('backups.hourly', true);

    expect($hourly?->filtersPass(app()))->toBeTrue();

    config()->set('backups.enabled', false);

    expect($hourly?->filtersPass(app()))->toBeFalse();
});
