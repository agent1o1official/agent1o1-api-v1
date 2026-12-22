<?php

declare(strict_types=1);

namespace App\Console\Commands\Skills;

use App\Actions\Skills\ReviewSkillSourceAccounts;
use App\Data\Skills\SourceAccount;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** List skill repositories that may have had a GitHub account attached on their own, and detach it when asked. */
#[Signature('skills:detach-source-accounts {--detach : Detach the accounts; without it nothing changes} {--before= : Only sources connected before this date}')]
#[Description('List skill sources with a GitHub account, and detach it where the source works without one')]
final class DetachSkillSourceAccountsCommand extends Command
{
    /** Execute the console command. */
    public function handle(ReviewSkillSourceAccounts $review): int
    {
        $before = $this->option('before');

        try {
            $before = is_string($before) ? CarbonImmutable::parse($before) : null;
        } catch (InvalidFormatException) {
            $this->components->error('Give --before as a date, such as 2026-12-22.');

            return self::FAILURE;
        }

        $this->components->warn('Which accounts were attached automatically was not recorded: some listed here may have been chosen on purpose. Use --before with the date accounts became an explicit choice.');

        $sources = $review->handle((bool) $this->option('detach'), $before);

        $this->table(
            ['Source', 'Workspace', 'Repository', 'Account', 'Scope', 'Result'],
            array_map(fn (SourceAccount $source): array => [$source->sourceId, $source->workspaceId, $source->repo, $source->account, $source->scope, $source->outcome->value], $sources),
        );

        foreach (array_unique(array_map(fn (SourceAccount $source): string => "{$source->outcome->value}: {$source->outcome->explanation()}", $sources)) as $line) {
            $this->line($line);
        }

        return self::SUCCESS;
    }
}
