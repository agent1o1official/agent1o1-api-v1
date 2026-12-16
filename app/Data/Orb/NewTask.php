<?php

declare(strict_types=1);

namespace App\Data\Orb;

use App\Enums\Orb\TaskOrigin;
use App\Enums\Orb\TaskPreset;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Orb\Tasks\TaskSchedules;

/**
 * A task to make for a member: what it is, its steps, and when it repeats or what starts it; a preset fills in whatever is left out.
 *
 * @phpstan-import-type TaskEvent from TaskSchedules
 */
final readonly class NewTask
{
    /**
     * @param  list<string>  $steps
     * @param  ?array<string, mixed>  $options  what a preset lets the member set
     * @param  ?array{cron?: ?string, run_once_at?: ?string, timezone?: ?string}  $schedule
     * @param  ?TaskEvent  $event  what starts it instead of a schedule
     */
    public function __construct(
        public User $user,
        public Workspace $workspace,
        public ?string $title = null,
        public ?string $instructions = null,
        public array $steps = [],
        public ?TaskPreset $preset = null,
        public ?array $schedule = null,
        public ?bool $quiet = null,
        public ?TaskOrigin $origin = null,
        public bool $needsInput = false,
        public ?array $options = null,
        public ?array $event = null,
    ) {}
}
