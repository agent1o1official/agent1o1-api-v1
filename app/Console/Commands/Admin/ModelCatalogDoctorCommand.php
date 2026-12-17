<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Services\Admin\Models\Operations\ModelHealthReport;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Show the model health report on the command line, failing when something is broken, so a deploy can stop on it. */
#[Signature('model-catalog:doctor {--fail-on-warnings : Fail on warnings too}')]
#[Description('Check the model catalogue, routes, prices, endpoints and keys, and report what is wrong')]
final class ModelCatalogDoctorCommand extends Command
{
    /** Execute the console command. */
    public function handle(ModelHealthReport $report): int
    {
        $result = $report->run();

        if ($result['findings'] === []) {
            $this->components->info('The model setup is healthy.');

            return self::SUCCESS;
        }

        $this->table(['Severity', 'Code', 'About', 'Message'], array_map(fn (array $finding): array => [strtoupper($finding['severity']), $finding['code'], $finding['subject']['slug'] ?? $finding['subject']['type'], $finding['message']], $result['findings']));
        ['errors' => $errors, 'warnings' => $warnings, 'info' => $info] = $result['summary'];
        $this->line("{$errors} errors, {$warnings} warnings, {$info} notes.");

        return $errors > 0 || ($warnings > 0 && $this->option('fail-on-warnings')) ? self::FAILURE : self::SUCCESS;
    }
}
