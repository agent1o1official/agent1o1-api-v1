<?php

declare(strict_types=1);

namespace Database\Factories\Admin;

use App\Enums\Admin\SuperAdminRole;
use App\Models\Admin\SuperAdmin;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;

/**
 * @extends Factory<SuperAdmin>
 */
class SuperAdminFactory extends Factory
{
    /** The password every factory-made super admin signs in with. */
    public const string PASSWORD = 'correct-horse-battery-staple-42';

    protected static ?string $password = null;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => static::$password ??= Hash::make(self::PASSWORD),
            'role' => SuperAdminRole::Viewer,
            'password_changed_at' => now(),
        ];
    }

    /** Give it a role. */
    public function role(SuperAdminRole $role): static
    {
        return $this->state(fn (): array => ['role' => $role]);
    }

    /** Give it confirmed two-factor sign-in. */
    public function withTwoFactor(): static
    {
        return $this->state(fn (): array => [
            'two_factor_secret' => new Google2FA()->generateSecretKey(),
            'two_factor_recovery_codes' => [],
            'two_factor_confirmed_at' => now(),
        ]);
    }
}
