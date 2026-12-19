<?php

declare(strict_types=1);

namespace App\Services\Runtime\Sandbox;

use App\Actions\Billing\DeductCredits;
use App\Contracts\Runtime\SandboxDriver;
use App\Data\Runtime\SandboxResult;
use App\Exceptions\Runtime\SandboxGone;
use App\Models\Runtime\Sandbox;
use App\Models\Runtime\Session;
use Illuminate\Database\Eloquent\Model;

/**
 * Run code on a session's own computer: reused while it lives, replaced when it stopped, and charged per started minute.
 */
final readonly class Sandboxes
{
    public function __construct(
        private SandboxManager $manager,
        private DeductCredits $deductCredits,
    ) {}

    /** Determine whether code can run at all. */
    public function available(): bool
    {
        return $this->manager->current()->isAvailable();
    }

    /**
     * Run code, getting the result and whether the computer was fresh; the run is charged on the given record.
     *
     * @return array{0: SandboxResult, 1: bool}
     */
    public function run(Session $session, string $language, string $code, ?Model $chargedFor = null): array
    {
        $driver = $this->manager->current();
        $idle = config()->integer('runtime.sandbox.idle_seconds');
        $sandbox = Sandbox::query()->where('session_id', $session->id)->first();
        $fresh = ! $sandbox instanceof Sandbox;

        if ($sandbox instanceof Sandbox) {
            try {
                $driver->keepAlive($sandbox->provider_sandbox_id, $idle);
            } catch (SandboxGone) {
                $sandbox->delete();
                $sandbox = null;
                $fresh = true;
            }
        }

        $sandbox ??= $this->start($driver, $session, $idle);

        try {
            $result = $driver->run($sandbox->provider_sandbox_id, $sandbox->access_token, $language, $code, config()->integer('runtime.sandbox.run_timeout_seconds'));
        } catch (SandboxGone) {
            $sandbox->delete();
            $sandbox = $this->start($driver, $session, $idle);
            $result = $driver->run($sandbox->provider_sandbox_id, $sandbox->access_token, $language, $code, config()->integer('runtime.sandbox.run_timeout_seconds'));
            $fresh = true;
        }

        $sandbox->forceFill(['last_used_at' => now(), 'seconds_used' => $sandbox->seconds_used + $result->seconds])->save();
        $credits = (int) ceil(max($result->seconds, 1) / 60) * config()->integer('runtime.sandbox.credits_per_minute');

        if ($credits > 0) {
            $this->deductCredits->handle($session->workspace, $credits, $chargedFor ?? $sandbox, 'Code run ('.max(1, (int) ceil($result->seconds / 60)).' min)');
        }

        return [$result, $fresh];
    }

    /**
     * Read a file from the session's computer; null when it has no computer, the computer stopped, or there is no such file.
     */
    public function readFile(Session $session, string $path): ?string
    {
        $sandbox = Sandbox::query()->where('session_id', $session->id)->first();

        if (! $sandbox instanceof Sandbox) {
            return null;
        }

        try {
            return $this->manager->current()->readFile($sandbox->provider_sandbox_id, $sandbox->access_token, $path);
        } catch (SandboxGone) {
            $sandbox->delete();

            return null;
        }
    }

    /** Start a computer for the session. */
    private function start(SandboxDriver $driver, Session $session, int $idle): Sandbox
    {
        $created = $driver->create($idle);

        return Sandbox::query()->create([
            'workspace_id' => $session->workspace_id,
            'session_id' => $session->id,
            'provider' => config()->string('runtime.sandbox.driver'),
            'provider_sandbox_id' => $created['id'],
            'access_token' => $created['access_token'],
            'last_used_at' => now(),
        ]);
    }
}
