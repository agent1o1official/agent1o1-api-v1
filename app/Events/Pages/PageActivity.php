<?php

declare(strict_types=1);

namespace App\Events\Pages;

use App\Models\Pages\Page;
use App\Services\Realtime\PayloadSize;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** Something changed in a page's builder (its comments, or an AI design), so everyone with it open refreshes that part. */
final class PageActivity implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;

    public string $workspaceId;

    public string $pageId;

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(Page $page, public string $kind, public array $data = [])
    {
        $this->workspaceId = $page->workspace_id;
        $this->pageId = $page->id;
    }

    /**
     * Get the channels the event broadcasts on.
     *
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("workspaces.{$this->workspaceId}.pages.{$this->pageId}")];
    }

    /** Get the event's broadcast name. */
    public function broadcastAs(): string
    {
        return "page.{$this->kind}";
    }

    /**
     * Get the data to broadcast.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return PayloadSize::fit($this->data);
    }
}
