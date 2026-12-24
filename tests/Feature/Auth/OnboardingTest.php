<?php

declare(strict_types=1);

use App\Enums\Workspaces\Role;
use App\Models\Auth\User;
use App\Models\Billing\Plan;
use App\Models\Workspaces\WorkspaceInvitation;
use App\Notifications\Auth\FinishOnboarding;
use App\Notifications\Workspaces\InvitedToWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->user = User::factory()->create(['current_workspace_id' => null])->refresh();
    Passport::actingAs($this->user);
});

it('walks a new member from no workspace to a finished onboarding, refusing the account steps until they are done', function (): void {
    Http::fake(['us.i.posthog.com/*' => Http::response(['status' => 1])]);
    config()->set('services.posthog.token', 'phc_test');
    Plan::factory()->create(['slug' => 'free', 'price_monthly' => 0, 'is_active' => true]);
    Plan::factory()->create(['slug' => 'pro', 'price_monthly' => 2900, 'is_active' => true]);

    $this->getJson('/api/v1/user/onboarding')->assertOk()->assertJsonPath('data.current_step', 'create_workspace')->assertJsonPath('data.percent', 0);
    $this->postJson('/api/v1/onboarding/complete')->assertUnprocessable();
    $this->postJson('/api/v1/onboarding/continue', ['step' => 'create_workspace'])->assertUnprocessable();
    $this->postJson('/api/v1/onboarding/skip', ['step' => 'choose_plan'])->assertUnprocessable();

    $this->postJson('/api/v1/workspaces', ['name' => 'Acme'])->assertCreated();
    $this->postJson('/api/v1/onboarding/continue', ['step' => 'create_workspace'])->assertOk()->assertJsonPath('data.current_step', 'role_selection');
    $this->postJson('/api/v1/onboarding/role', ['role' => 'founder'])->assertOk()->assertJsonPath('data.current_step', 'choose_template')->assertJsonPath('data.job_role', 'founder');
    $this->postJson('/api/v1/onboarding/skip', ['step' => 'choose_template'])->assertOk()->assertJsonPath('data.steps.2.skipped', true)->assertJsonPath('data.steps.2.completed', false);

    $this->postJson('/api/v1/onboarding/plan', ['plan' => 'pro'])->assertUnprocessable();
    $this->postJson('/api/v1/onboarding/plan', ['plan' => 'free'])->assertOk()->assertJsonPath('data.current_step', 'connect_ai');
    $this->postJson('/api/v1/onboarding/invite-team', ['emails' => ['sam@acme.test'], 'role' => 'viewer'])->assertOk();
    $this->postJson('/api/v1/onboarding/invite-team', ['emails' => ['kim@acme.test'], 'role' => 'owner'])->assertUnprocessable();
    expect(WorkspaceInvitation::query()->sole()->role)->toBe(Role::Viewer);

    $this->postJson('/api/v1/onboarding/discovery', ['source' => 'youtube'])->assertOk()->assertJsonPath('data.discovery_answered', true);
    $this->postJson('/api/v1/onboarding/complete')->assertOk()->assertJsonPath('data.completed', true)->assertJsonPath('data.percent', 100);
    $this->postJson('/api/v1/user/dismiss-onboarding')->assertOk()->assertJsonPath('data.dismissed', true);
    $this->postJson('/api/v1/onboarding/complete')->assertOk();
    $this->postJson('/api/v1/user/dismiss-onboarding')->assertOk();

    $onboarding = Http::recorded()->map(fn (array $pair): array => $pair[0]->data())->filter(fn (array $sent): bool => str_starts_with($sent['event'], 'onboarding_'))->values();
    expect($onboarding->map(fn (array $sent): string => trim($sent['event'].' '.($sent['properties']['step'] ?? '')))->all())->toBe([
        'onboarding_step_completed create_workspace', 'onboarding_step_completed role_selection', 'onboarding_step_skipped choose_template',
        'onboarding_step_completed choose_plan', 'onboarding_step_completed invite_team', 'onboarding_completed', 'onboarding_dismissed',
    ])->and($onboarding->pluck('distinct_id')->unique()->all())->toBe([$this->user->id]);
});

it('reminds a member who left onboarding unfinished once', function (): void {
    Notification::fake();
    User::query()->whereKey($this->user->id)->update(['created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2)]);
    User::factory()->create(['onboarding_completed_at' => now()->subDay(), 'created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2)]);

    $this->artisan('onboarding:remind')->assertSuccessful();
    $this->artisan('onboarding:remind')->assertSuccessful();

    Notification::assertSentTimes(FinishOnboarding::class, 1);
    Notification::assertSentTo($this->user, FinishOnboarding::class);
});

it('does not count the plan as chosen when a later step is skipped first', function (): void {
    Plan::factory()->create(['slug' => 'free', 'price_monthly' => 0, 'is_active' => true]);

    $this->postJson('/api/v1/workspaces', ['name' => 'Acme'])->assertCreated();
    $this->postJson('/api/v1/onboarding/continue', ['step' => 'create_workspace'])->assertOk();
    $this->postJson('/api/v1/onboarding/skip', ['step' => 'connect_ai'])->assertOk()->assertJsonPath('data.current_step', 'role_selection');
    $this->postJson('/api/v1/onboarding/complete')->assertUnprocessable();

    $this->postJson('/api/v1/onboarding/plan', ['plan' => 'free'])->assertOk()->assertJsonPath('data.current_step', 'connect_ai');
    $this->postJson('/api/v1/onboarding/complete')->assertOk()->assertJsonPath('data.completed', true);
});

it('sends the personal note with the invitations, as plain text', function (): void {
    Notification::fake();
    $this->postJson('/api/v1/workspaces', ['name' => 'Acme'])->assertCreated();
    $this->postJson('/api/v1/onboarding/invite-team', ['emails' => ['sam@acme.test'], 'personal_note' => str_repeat('a', 1001)])->assertUnprocessable();

    $this->postJson('/api/v1/onboarding/invite-team', ['emails' => ['sam@acme.test'], 'personal_note' => "Join us!\n\n[Click](https://evil.test) <b>now</b>"])->assertOk();

    Notification::assertSentOnDemand(InvitedToWorkspace::class, function (InvitedToWorkspace $notification): bool {
        $html = (string) $notification->toMail(new AnonymousNotifiable)->render();

        return str_contains($html, 'Join us!') && str_contains($html, '[Click](https://evil.test) &lt;b&gt;now&lt;/b&gt;') && ! str_contains($html, 'href="https://evil.test"');
    });
});
