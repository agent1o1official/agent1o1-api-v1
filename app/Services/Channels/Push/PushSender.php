<?php

declare(strict_types=1);

namespace App\Services\Channels\Push;

use App\Contracts\Channels\PushDriver;
use App\Data\Channels\PushMessage;
use App\Jobs\Channels\SendPushJob;
use App\Models\Auth\User;
use App\Models\Channels\Device;

/** Push a message to every device of a member that takes pushes, each on the queue. */
final readonly class PushSender
{
    public function __construct(private PushManager $push) {}

    /** Queue the pushes, counting them. */
    public function toUser(User $user, PushMessage $message): int
    {
        $devices = Device::query()->whereBelongsTo($user)->where('push_enabled', true)->whereNotNull('push_token')->get()
            ->filter(fn (Device $device): bool => $this->push->for($device->platform) instanceof PushDriver);

        foreach ($devices as $device) {
            dispatch(new SendPushJob($device->id, $message))->afterCommit();
        }

        return $devices->count();
    }
}
