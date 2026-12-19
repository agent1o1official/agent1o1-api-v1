<?php

declare(strict_types=1);

namespace App\Services\Ai\Routing;

use App\Data\Ai\CredentialRef;
use App\Data\Ai\SourcePreference;
use App\Enums\Ai\ModelSourceKind;
use Closure;

/**
 * Order the ways a call can run: for each provider of the model, the workspace's key first, then the platform's.
 *
 * A preferred source moves to the front; a strict one is the only one tried.
 */
final class RoutePlanner
{
    /**
     * Plan the hops.
     *
     * @param  array<string, string>  $chain  provider to model id, first choice first
     * @param  array<string, CredentialRef>  $credentials  the key to use per provider
     * @param  Closure(string): bool  $configured  whether the platform has a key for a provider
     * @param  Closure(string, string): bool  $priced  whether the platform may call a provider's model at its price
     *
     * @return array{hops: list<array{provider: string, model: string, credential: ?CredentialRef}>, unpriced: int, strict: bool}
     */
    public function plan(array $chain, array $credentials, bool $platformAllowed, Closure $configured, Closure $priced, ?SourcePreference $preference = null, ?string $preferredRouteProvider = null): array
    {
        $only = match ($preference?->kind) {
            ModelSourceKind::Platform => $preferredRouteProvider !== null && isset($chain[$preferredRouteProvider]) ? $preferredRouteProvider : null,
            ModelSourceKind::OwnKey => isset($chain[(string) $preference->provider]) ? (string) $preference->provider : null,
            default => null,
        };

        $platformOnly = false;
        $ownKeyOnly = false;

        if ($only !== null) {
            $chain = [$only => $chain[$only]] + $chain;
            $platformOnly = $preference->strict && $preference->kind === ModelSourceKind::Platform;
            $ownKeyOnly = $preference->strict && $preference->kind === ModelSourceKind::OwnKey;
            $only = $preference->strict ? $only : null;
        }

        $hops = [];
        $unpriced = 0;

        foreach ($chain as $provider => $model) {
            if ($only !== null && $provider !== $only) {
                continue;
            }

            if (isset($credentials[$provider]) && ! $platformOnly) {
                $hops[] = ['provider' => $provider, 'model' => $model, 'credential' => $credentials[$provider]];
            }

            if ($ownKeyOnly || ! $platformAllowed || ! $configured($provider)) {
                continue;
            }

            if (! $priced($provider, $model)) {
                $unpriced++;

                continue;
            }

            $hops[] = ['provider' => $provider, 'model' => $model, 'credential' => null];
        }

        return ['hops' => $hops, 'unpriced' => $unpriced, 'strict' => $only !== null];
    }
}
