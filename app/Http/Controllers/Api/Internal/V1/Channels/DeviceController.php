<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Channels;

use App\Actions\Channels\RegisterDevice;
use App\Enums\Channels\DevicePlatform;
use App\Http\Controllers\Controller;
use App\Http\Requests\Channels\StoreDeviceRequest;
use App\Http\Requests\Channels\UpdateDeviceRequest;
use App\Http\Resources\Channels\DeviceResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Channels\Device;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** List, register, change and remove the signed-in member's own devices. */
final class DeviceController extends Controller
{
    /** List them, latest seen first. */
    public function index(#[CurrentUser] User $user): JsonResponse
    {
        return ApiResponse::success(['devices' => DeviceResource::collection(Device::query()->whereBelongsTo($user)->latest('last_seen_at')->get())]);
    }

    /** Register one, or refresh the one with this push token. */
    public function store(StoreDeviceRequest $request, #[CurrentUser] User $user, RegisterDevice $register): JsonResponse
    {
        $device = $register->handle(
            $user,
            DevicePlatform::from($request->string('platform')->toString()),
            $request->filled('push_token') ? $request->string('push_token')->toString() : null,
            $request->filled('name') ? $request->string('name')->toString() : null,
            $request->filled('app_version') ? $request->string('app_version')->toString() : null,
        );

        return ApiResponse::created(['device' => DeviceResource::make($device)], 'Device registered.');
    }

    /** Change one. */
    public function update(UpdateDeviceRequest $request, Device $device, #[CurrentUser] User $user): JsonResponse
    {
        abort_if($device->user_id !== $user->id, 404);

        $device->forceFill([...$request->validated(), 'last_seen_at' => now()])->save();

        return ApiResponse::success(['device' => DeviceResource::make($device)], 'Device updated.');
    }

    /** Remove one, as when signing out on it. */
    public function destroy(Device $device, #[CurrentUser] User $user): Response
    {
        abort_if($device->user_id !== $user->id, 404);

        $device->delete();

        return ApiResponse::noContent();
    }
}
