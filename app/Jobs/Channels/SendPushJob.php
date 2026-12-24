<?php

declare(strict_types=1);

namespace App\Jobs\Channels;

use App\Contracts\Channels\PushDriver;
use App\Data\Channels\PushMessage;
use App\Exceptions\Channels\PushTokenInvalid;
use App\Models\Channels\Device;
use App\Services\Channels\Push\PushManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

/** Push one message to one device, forgetting a token the service no longer accepts. */
#[Timeout(30)]
#[Tries(3)]
#[Backoff([10, 60])]
final class SendPushJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $deviceId,
        public PushMessage $message,
    ) {
        $lane = config('queue.lanes.channels');
        $this->onQueue(is_string($lane) ? $lane : null);
    }

    /** Push it. */
    public function handle(PushManager $push): void
    {
        $device = Device::query()->find($this->deviceId);

        if (! $device instanceof Device || $device->push_token === null || ! $device->push_enabled) {
            return;
        }

        $driver = $push->for($device->platform);

        if (! $driver instanceof PushDriver) {
            return;
        }

        try {
            $driver->send($device, $this->message);
        } catch (PushTokenInvalid) {
            $device->forceFill(['push_token' => null])->save();
        }
    }
}
