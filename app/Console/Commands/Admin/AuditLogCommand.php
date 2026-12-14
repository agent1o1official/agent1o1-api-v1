<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Console\Commands\Admin\Concerns\HandlesSuperAdmins;
use App\Models\Admin\SuperAdminAuditLog;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/** Read the super admin audit log from the command line, for when the panel itself is out of reach. */
#[Signature('super-admin:audit-log {--admin= : Only this admin\'s email} {--action= : Only actions starting with this} {--limit=50 : How many entries}')]
#[Description('Show the latest super admin audit log entries')]
final class AuditLogCommand extends Command
{
    use HandlesSuperAdmins;

    /** Execute the console command. */
    public function handle(): int
    {
        if (! $this->superAdminEnabled()) {
            return self::FAILURE;
        }

        $admin = $this->option('admin');
        $action = $this->option('action');
        $limit = max(1, min((int) $this->option('limit'), 1000));

        $entries = SuperAdminAuditLog::query()->with('admin')
            ->when(is_string($admin) && $admin !== '', fn (Builder $query): Builder => $query->whereHas('admin', fn (Builder $admins): Builder => $admins->where('email', $admin)))
            ->when(is_string($action) && $action !== '', fn (Builder $query): Builder => $query->whereLike('action', "{$action}%"))
            ->orderByDesc('sequence')->limit($limit)->get();

        $this->table(['#', 'When', 'Who', 'Action', 'Subject', 'Reason'], $entries->map(fn (SuperAdminAuditLog $entry): array => [
            $entry->sequence,
            $entry->created_at?->toDateTimeString(),
            $entry->admin->email ?? $entry->getAttribute('actor_label'),
            $entry->getAttribute('action'),
            trim(Cast::string($entry->getAttribute('subject_type') ?? '').' '.Cast::string($entry->getAttribute('subject_id') ?? '')),
            $entry->getAttribute('reason'),
        ])->all());

        return self::SUCCESS;
    }
}
