<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Services\Admin\Alerts\AlertDelivery;
use App\Services\Admin\Operations\OperationsBoard;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Send each morning one message listing the checklist tasks that are due and the automatic checks that fail; nothing when all is done. */
#[Signature('super-admin:operations-digest')]
#[Description('Send a daily reminder of the operations checklist items that need attention')]
final class OperationsDigestCommand extends Command
{
    private const int LISTED = 25;

    /** Execute the console command. */
    public function handle(OperationsBoard $board, AlertDelivery $delivery): int
    {
        $state = $board->board();
        $failing = array_values(array_filter($state['checks'], fn (array $check): bool => ! $check['ok']));
        $due = array_values(array_filter($state['tasks'], fn (array $task): bool => ($task['state'] ?? null) === 'due'));

        if ($failing === [] && $due === []) {
            $this->components->info('Nothing on the checklist needs attention.');

            return self::SUCCESS;
        }

        $lines = [
            ...array_map(fn (array $check): string => "[Failing] {$check['title']}: {$check['detail']}", $failing),
            ...array_map(fn (array $task): string => '[Due] '.Cast::string($task['title'] ?? ''), $due),
        ];
        $count = count($lines);

        $delivery->send('operations_digest', "{$count} checklist items need attention", [
            'items' => implode("\n", array_slice($lines, 0, self::LISTED)),
            'failing_checks' => count($failing),
            'due_tasks' => count($due),
        ], $failing === [] ? 'info' : 'warning');
        $this->components->info("Reminder for {$count} items sent.");

        return self::SUCCESS;
    }
}
