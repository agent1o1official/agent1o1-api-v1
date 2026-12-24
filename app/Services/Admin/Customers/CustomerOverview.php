<?php

declare(strict_types=1);

namespace App\Services\Admin\Customers;

use App\Enums\Admin\SuperAdminAbility;
use App\Models\Admin\SuperAdmin;
use App\Models\Admin\SuperAdminAccountNote;
use App\Models\Admin\SuperAdminAuditLog;
use App\Models\Auth\User;
use App\Models\Runs\Run;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;

/** Everything a customer page's header needs in one read: tags, run health and the last thing a super admin did, leaving out and naming what the admin may not see. */
final readonly class CustomerOverview
{
    public const int REFUND_DAYS = 90;

    public function __construct(private CustomerAnnotations $annotations, private RunActivity $activity) {}

    /**
     * Build it.
     *
     * @return array<string, mixed>
     */
    public function for(SuperAdmin $admin, User|Workspace $subject): array
    {
        $type = CustomerSubjects::label($subject);
        $skipped = [];
        $data = [
            'type' => $type,
            'tags' => $this->annotations->tags($subject),
            'notes_count' => SuperAdminAccountNote::query()->where('subject_type', $type)->where('subject_id', $subject->id)->count(),
        ];

        if ($admin->hasAbility(SuperAdminAbility::RunsView)) {
            $data['runs'] = $this->activity->of($subject instanceof Workspace ? Run::query()->where('workspace_id', $subject->id) : Run::query()->where('triggered_by', $subject->id));
        } else {
            $skipped[] = 'runs';
        }

        if ($admin->hasAbility(SuperAdminAbility::AuditView)) {
            $data['last_admin_action'] = $this->lastAdminAction($type, $subject->id);

            if ($subject instanceof Workspace) {
                $data['refunds'] = ['count' => SuperAdminAuditLog::query()->where('subject_type', $type)->where('subject_id', $subject->id)->where('action', 'billing.refunded')->where('created_at', '>=', now()->subDays(self::REFUND_DAYS))->count(), 'days' => self::REFUND_DAYS];
            }
        } else {
            $skipped[] = 'audit';
        }

        return $data + ['skipped' => $skipped];
    }

    /**
     * Get the newest change a super admin made to the record; only looking doesn't count.
     *
     * @return ?array{at: mixed, by: ?string, action: string, reason: ?string}
     */
    private function lastAdminAction(string $type, string $id): ?array
    {
        $entry = SuperAdminAuditLog::query()->with('admin')->where('subject_type', $type)->where('subject_id', $id)
            ->whereNotLike('action', '%viewed')->orderByDesc('sequence')->first();

        return $entry === null ? null : ['at' => $entry->created_at, 'by' => $entry->admin->name ?? $entry->actor_label, 'action' => Cast::string($entry->getAttribute('action')), 'reason' => $entry->getAttribute('reason') === null ? null : Cast::string($entry->getAttribute('reason'))];
    }
}
