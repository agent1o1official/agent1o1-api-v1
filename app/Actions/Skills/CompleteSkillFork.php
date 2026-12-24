<?php

declare(strict_types=1);

namespace App\Actions\Skills;

use App\Enums\Skills\SkillSourceStatus;
use App\Models\Skills\SkillSource;
use App\Services\Skills\Sources\SkillForks;
use RuntimeException;

/** Switch a skill source to its fork, once GitHub has made it. */
final readonly class CompleteSkillFork
{
    public function __construct(private SkillForks $forks) {}

    /**
     * Try the switch; a failure is kept on the source.
     *
     * @throws RuntimeException
     */
    public function handle(SkillSource $source): void
    {
        try {
            $this->forks->complete($source);
        } catch (RuntimeException $exception) {
            $source->forceFill(['status' => SkillSourceStatus::Failed, 'last_error' => $exception->getMessage()])->save();

            throw $exception;
        }
    }
}
