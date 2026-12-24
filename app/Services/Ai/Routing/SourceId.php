<?php

declare(strict_types=1);

namespace App\Services\Ai\Routing;

use App\Data\Ai\SourcePreference;
use App\Enums\Ai\ModelSourceKind;
use App\Models\Ai\ModelRoute;

/**
 * The ids the model picker uses for a model's sources: automatic, a platform route, or the workspace's own key.
 *
 * A route's id is an opaque hash, so members never see which provider a platform route runs on.
 */
final class SourceId
{
    public const string AUTOMATIC = 'auto';

    private const string OWN_KEY_PREFIX = 'key:';

    /** Get the id of a platform route. */
    public static function forRoute(string $routeId): string
    {
        return 'src_'.substr(hash_hmac('sha256', $routeId, config()->string('app.key')), 0, 24);
    }

    /** Get the id of the workspace's own key for a provider. */
    public static function forOwnKey(string $provider): string
    {
        return self::OWN_KEY_PREFIX.$provider;
    }

    /** Get the id of a preference. */
    public static function forPreference(SourcePreference $preference): string
    {
        return match ($preference->kind) {
            ModelSourceKind::Platform => self::forRoute((string) $preference->routeId),
            ModelSourceKind::OwnKey => self::forOwnKey((string) $preference->provider),
            ModelSourceKind::Automatic => self::AUTOMATIC,
        };
    }

    /**
     * Turn an id back into a preference, among a model's enabled routes; null when it names none of them.
     *
     * @param  iterable<ModelRoute>  $routes
     */
    public static function resolve(string $id, iterable $routes, bool $strict = false): ?SourcePreference
    {
        if ($id === self::AUTOMATIC) {
            return SourcePreference::automatic();
        }

        foreach ($routes as $route) {
            if (str_starts_with($id, self::OWN_KEY_PREFIX) && $route->execution_provider === substr($id, strlen(self::OWN_KEY_PREFIX))) {
                return SourcePreference::ownKey($route->execution_provider, $strict);
            }

            if (hash_equals(self::forRoute($route->id), $id)) {
                return SourcePreference::platform($route->id, $strict);
            }
        }

        return null;
    }
}
