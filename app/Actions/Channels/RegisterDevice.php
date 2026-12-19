<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Enums\Channels\DevicePlatform;
use App\Models\Auth\User;
use App\Models\Channels\Device;
use Illuminate\Support\Facades\DB;

/**
 * Register a member's device, or refresh one already known by its push token.
 *
 * A push token moves with the device, so a token another member registered
 * before (a phone that changed hands) is taken over.
 */
final readonly class RegisterDevice
{
    /** Register it. */
    public function handle(User $user, DevicePlatform $platform, ?string $pushToken = null, ?string $name = null, ?string $appVersion = null): Device
    {
        return DB::transaction(function () use ($user, $platform, $pushToken, $name, $appVersion): Device {
            $device = $pushToken === null ? null : Device::query()->where('push_token', $pushToken)->lockForUpdate()->first();
            $device ??= new Device;

            $device->forceFill([
                'user_id' => $user->id,
                'platform' => $platform,
                'push_token' => $pushToken,
                'name' => $name ?? $device->name,
                'app_version' => $appVersion,
                'last_seen_at' => now(),
            ])->save();

            return $device;
        });
    }
}
