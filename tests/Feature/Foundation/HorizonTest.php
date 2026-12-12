<?php

declare(strict_types=1);

use App\Models\Auth\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Gate;

it('lets listed emails view horizon', function (): void {
    config()->set('horizon.allowed_emails', ['admin@example.com']);

    $admin = User::factory()->make(['email' => 'admin@example.com']);
    $member = User::factory()->make(['email' => 'member@example.com']);

    expect(Gate::forUser($admin)->allows('viewHorizon'))->toBeTrue()
        ->and(Gate::forUser($member)->allows('viewHorizon'))->toBeFalse();
});

it('records horizon metrics every five minutes', function (): void {
    $snapshot = collect(resolve(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, 'horizon:snapshot'));

    expect($snapshot)->not->toBeNull()
        ->and($snapshot?->expression)->toBe('*/5 * * * *');
});
