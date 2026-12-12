<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Gate;

it('lets listed emails view horizon', function (): void {
    config()->set('horizon.allowed_emails', ['admin@example.com']);

    $admin = User::factory()->make(['email' => 'admin@example.com']);
    $member = User::factory()->make(['email' => 'member@example.com']);

    expect(Gate::forUser($admin)->allows('viewHorizon'))->toBeTrue()
        ->and(Gate::forUser($member)->allows('viewHorizon'))->toBeFalse();
});
