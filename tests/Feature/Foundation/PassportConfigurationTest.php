<?php

declare(strict_types=1);

use Carbon\CarbonInterval;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Laravel\Passport\Passport;

it('issues short-lived access tokens with longer refresh tokens', function (): void {
    expect(CarbonInterval::instance(Passport::tokensExpireIn())->totalMinutes)->toEqual(60)
        ->and(CarbonInterval::instance(Passport::refreshTokensExpireIn())->totalDays)->toEqual(30)
        ->and(CarbonInterval::instance(Passport::personalAccessTokensExpireIn())->totalMonths)->toEqual(6);
});

it('purges expired and revoked tokens every day', function (): void {
    $purge = collect(resolve(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, 'passport:purge'));

    expect($purge)->not->toBeNull()
        ->and($purge?->expression)->toBe('0 0 * * *');
});
