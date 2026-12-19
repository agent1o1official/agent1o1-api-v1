<?php

declare(strict_types=1);

namespace App\Console\Commands\Channels;

use App\Services\Channels\ChannelDoctor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Show which channels are set up on this server and the addresses to paste into each platform; fail when one is half set up, so a deploy can stop on it. */
#[Signature('channels:doctor {--json : Print the checks as JSON}')]
#[Description('Check the channels (Slack, Discord, Teams, email, push, chat pages) are set up on this server')]
final class ChannelDoctorCommand extends Command
{
    /** Execute the console command. */
    public function handle(ChannelDoctor $doctor): int
    {
        $checks = $doctor->checks();
        $problems = $doctor->problems();

        if ($this->option('json')) {
            $this->line((string) json_encode(['channels' => $checks, 'problems' => $problems], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            foreach ($checks as $check) {
                $this->line(match ($check['status']) {
                    'ok' => "<info>✓ {$check['channel']}</info>",
                    'off' => "<comment>– {$check['channel']}: off</comment>",
                    default => "<error>✗ {$check['channel']}: missing ".implode(', ', $check['missing']).'</error>',
                });

                foreach ($check['endpoints'] as $name => $url) {
                    $this->line("    {$name}: {$url}");
                }

                foreach ($check['notes'] as $note) {
                    $this->line("    {$note}");
                }
            }

            foreach ($problems as $problem) {
                $this->components->error($problem);
            }
        }

        $incomplete = array_filter($checks, fn (array $check): bool => $check['status'] === 'incomplete');

        return $incomplete === [] && $problems === [] ? self::SUCCESS : self::FAILURE;
    }
}
