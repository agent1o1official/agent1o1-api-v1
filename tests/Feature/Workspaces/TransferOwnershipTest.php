<?php

declare(strict_types=1);

use App\Actions\Workspaces\TransferOwnership;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Workspaces\Role;
use App\Models\Auth\User;
use App\Models\Billing\BillingCustomer;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use App\Notifications\Auth\ConfirmationCode;
use App\Notifications\Workspaces\OwnershipTransferred;
use App\Services\Billing\Credits\CreditGate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\Passport;
use Stripe\ApiRequestor;

uses(RefreshDatabase::class);

beforeEach(fn () => Notification::fake());

/**
 * Make a workspace with one more member, and get it with that member.
 *
 * @return array{Workspace, User}
 */
function workspaceWithMember(Role $role = Role::Editor): array
{
    $member = User::factory()->create(['name' => 'Ada']);

    return [Workspace::factory()->withMember($member, $role)->create(['name' => 'Acme']), $member];
}

it('makes the member the owner and keeps the previous owner as an admin', function (): void {
    [$workspace, $ada] = workspaceWithMember();
    $previous = $workspace->owner;
    Passport::actingAs($previous);

    $this->postJson("/api/v1/workspaces/{$workspace->id}/transfer-ownership", ['user_id' => $ada->id, 'current_password' => 'password'])
        ->assertOk()
        ->assertJsonPath('data.workspace.owner_id', $ada->id)
        ->assertJsonPath('data.workspace.role', 'admin');

    $workspace = $workspace->fresh();
    $entry = $workspace->auditLogs()->where('action', 'workspace.ownership_transferred')->sole();

    expect($workspace->owner_id)->toBe($ada->id)
        ->and($workspace->members()->where('role', Role::Owner)->pluck('user_id')->all())->toBe([$ada->id])
        ->and($workspace->roleOf($ada))->toBe(Role::Owner)
        ->and($workspace->fresh()->roleOf($previous))->toBe(Role::Admin)
        ->and($entry->actor_id)->toBe($previous->id)
        ->and($entry->metadata)->toBe(['user_id' => $ada->id, 'previous_owner_id' => $previous->id]);

    Notification::assertSentTo([$ada, $previous], OwnershipTransferred::class, fn (OwnershipTransferred $notification): bool => $notification->title === 'Ada now owns Acme');
});

it('lets the previous owner leave afterwards', function (): void {
    [$workspace, $ada] = workspaceWithMember();
    $previous = $workspace->owner;
    Passport::actingAs($previous);

    $this->postJson("/api/v1/workspaces/{$workspace->id}/leave")->assertForbidden();
    $this->postJson("/api/v1/workspaces/{$workspace->id}/transfer-ownership", ['user_id' => $ada->id, 'current_password' => 'password'])->assertOk();
    $this->postJson("/api/v1/workspaces/{$workspace->id}/leave")->assertNoContent();

    expect($workspace->members()->pluck('user_id')->all())->toBe([$ada->id]);
});

it('refuses everyone but the owner', function (Role $role): void {
    [$workspace, $ada] = workspaceWithMember($role);
    Passport::actingAs($ada);

    $this->postJson("/api/v1/workspaces/{$workspace->id}/transfer-ownership", ['user_id' => $ada->id, 'current_password' => 'password'])->assertForbidden();

    expect($workspace->fresh()->owner_id)->toBe($workspace->owner_id);
})->with([Role::Admin, Role::Editor, Role::Member, Role::Viewer]);

it('asks for the owner\'s password', function (array $proof): void {
    [$workspace, $ada] = workspaceWithMember();
    Passport::actingAs($workspace->owner);

    $this->postJson("/api/v1/workspaces/{$workspace->id}/transfer-ownership", ['user_id' => $ada->id, ...$proof])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('current_password');

    expect($workspace->fresh()->owner_id)->toBe($workspace->owner_id);
})->with(['missing' => [[]], 'wrong' => [['current_password' => 'wrong']]]);

it('takes an emailed code from an owner without a password, and keeps it when the member is refused', function (): void {
    [$workspace, $ada] = workspaceWithMember();
    $workspace->owner->forceFill(['has_password' => false])->save();
    Passport::actingAs($workspace->owner);
    $this->postJson('/api/v1/user/confirmation-code')->assertOk();
    $code = Notification::sent($workspace->owner, ConfirmationCode::class)->sole()->code;

    $this->postJson("/api/v1/workspaces/{$workspace->id}/transfer-ownership", ['user_id' => User::factory()->create()->id, 'confirmation_code' => $code])->assertJsonValidationErrors('user_id');
    $this->postJson("/api/v1/workspaces/{$workspace->id}/transfer-ownership", ['user_id' => $ada->id, 'confirmation_code' => $code])->assertOk();
});

it('only transfers to another active member', function (Closure $recipient, string $message): void {
    [$workspace] = workspaceWithMember();
    Passport::actingAs($workspace->owner);

    $this->postJson("/api/v1/workspaces/{$workspace->id}/transfer-ownership", ['user_id' => $recipient($workspace), 'current_password' => 'password'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.user_id.0', $message);

    expect($workspace->fresh()->owner_id)->toBe($workspace->owner_id);
})->with([
    'the owner' => [fn (Workspace $workspace): string => $workspace->owner_id, 'Choose another member of this workspace.'],
    'a member of another workspace' => [fn (): string => Workspace::factory()->create()->owner_id, 'Choose another member of this workspace.'],
    'a suspended member' => [function (Workspace $workspace): string {
        $member = $workspace->users()->whereKeyNot($workspace->owner_id)->sole();
        $member->forceFill(['suspended_at' => now()])->save();

        return $member->id;
    }, "This person's account is suspended, so they can't own a workspace."],
]);

it('refuses a second transfer by someone who has just given the workspace away', function (): void {
    [$workspace, $ada] = workspaceWithMember();
    $previous = $workspace->owner;
    $transfer = resolve(TransferOwnership::class);
    $transfer->handle($workspace->fresh(), $previous, $ada->id);

    expect(fn () => $transfer->handle($workspace, $previous, $ada->id))->toThrow(AuthorizationException::class);
});

it('gives no second helping of free credits to someone who gives their first workspace away', function (): void {
    syncSetup('plans');
    [$workspace, $ada] = workspaceWithMember();
    $previous = $workspace->owner;

    resolve(TransferOwnership::class)->handle($workspace, $previous, $ada->id);
    $next = Workspace::factory()->create(['owner_id' => $previous->id]);

    expect(resolve(CreditGate::class)->available($workspace->fresh()))->toBe(100)
        ->and(resolve(CreditGate::class)->available($next))->toBe(0);
});

it('says a renewing plan still charges the payment method saved before, and links to billing', function (PaymentGateway $gateway, string $advice): void {
    [$workspace, $ada] = workspaceWithMember();
    Subscription::factory()->create(['workspace_id' => $workspace->id, 'gateway' => $gateway]);

    resolve(TransferOwnership::class)->handle($workspace, $workspace->owner, $ada->id);

    Notification::assertSentTo($ada, OwnershipTransferred::class, fn (OwnershipTransferred $notification): bool => str_contains((string) $notification->body, 'payment method saved before the transfer')
        && str_contains((string) $notification->body, $advice)
        && str_ends_with((string) $notification->actionUrl(), "/{$workspace->id}/settings/billing")
        && $notification->type->actionLabel($notification->data) === 'Open billing');
})->with([
    'Stripe, where the card can be changed' => [PaymentGateway::Stripe, 'Ada should add their own in Billing.'],
    'Razorpay, where it can not' => [PaymentGateway::Razorpay, 'Ada should cancel it in Billing and subscribe again when it ends.'],
]);

it('says nothing about payment when no plan renews', function (): void {
    [$workspace, $ada] = workspaceWithMember();
    Subscription::factory()->create(['workspace_id' => $workspace->id, 'ends_at' => now()->addWeek()]);

    resolve(TransferOwnership::class)->handle($workspace, $workspace->owner, $ada->id);

    Notification::assertSentTo($ada, OwnershipTransferred::class, fn (OwnershipTransferred $notification): bool => ! str_contains((string) $notification->body, 'payment method')
        && str_ends_with((string) $notification->actionUrl(), "/{$workspace->id}/settings/members"));
});

it('moves Stripe\'s billing emails to the new owner, unless another address was chosen for them', function (?string $chosen, bool $moves): void {
    [$workspace, $ada] = workspaceWithMember();
    BillingCustomer::query()->create(['workspace_id' => $workspace->id, 'gateway' => PaymentGateway::Stripe, 'gateway_customer_id' => 'cus_acme']);
    $customer = ['id' => 'cus_acme', 'object' => 'customer', 'email' => $chosen ?? strtoupper($workspace->owner->email)];
    $stripe = fakePayments(['GET /v1/customers/cus_acme' => $customer, 'POST /v1/customers/cus_acme' => $customer]);

    resolve(TransferOwnership::class)->handle($workspace, $workspace->owner, $ada->id);

    $sent = array_values(array_filter($stripe->requests, fn (array $request): bool => $request['method'] === 'POST'));
    expect(array_column(array_column($sent, 'params'), 'email'))->toBe($moves ? [$ada->email] : []);
    ApiRequestor::setHttpClient(null);
})->with([
    'the previous owner\'s address' => [null, true],
    'an address chosen for billing' => ['accounts@acme.test', false],
]);
