<?php

declare(strict_types=1);

namespace App\Services\Integrations\Registry;

use App\Contracts\Integrations\Node;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use ReflectionClass;
use RuntimeException;

/**
 * Find every node class under the Integrations folders, by its AsNode attribute.
 *
 * `php artisan optimize` writes the result to a cache file, so production never scans.
 */
final readonly class NodeDiscovery
{
    public function __construct(
        private Filesystem $files,
    ) {}

    /** Get the cache file's path. */
    public static function cachePath(): string
    {
        return app()->bootstrapPath('cache/nodes.json');
    }

    /**
     * Get every node type, mapped to its class: from the cache file when there is one.
     *
     * @return array<string, class-string<Node>>
     */
    public function nodes(): array
    {
        if (! $this->files->exists(self::cachePath())) {
            return $this->discover();
        }

        $nodes = [];

        foreach ($this->files->json(self::cachePath()) as $type => $class) {
            if (is_string($class) && is_subclass_of($class, Node::class)) {
                $nodes[(string) $type] = $class;
            }
        }

        return $nodes;
    }

    /**
     * Scan the folders for nodes.
     *
     * @return array<string, class-string<Node>>
     *
     * @throws RuntimeException when two nodes claim one type
     */
    public function discover(): array
    {
        $nodes = [];

        foreach ([app_path('Services/Integrations/Nodes'), app_path('Services/Integrations/Apps')] as $directory) {
            if (! $this->files->isDirectory($directory)) {
                continue;
            }

            foreach ($this->files->allFiles($directory) as $file) {
                $class = 'App\\'.Str::of($file->getRealPath())->after(realpath(app_path()).DIRECTORY_SEPARATOR)->beforeLast('.php')->replace(DIRECTORY_SEPARATOR, '\\')->toString();

                if (! class_exists($class) || ! is_subclass_of($class, Node::class) || new ReflectionClass($class)->isAbstract()) {
                    continue;
                }

                $attribute = AsNode::of($class) ?? throw new RuntimeException("Node [{$class}] has no AsNode attribute.");

                if (isset($nodes[$attribute->type])) {
                    throw new RuntimeException("Nodes [{$nodes[$attribute->type]}] and [{$class}] both claim type [{$attribute->type}].");
                }

                $nodes[$attribute->type] = $class;
            }
        }

        ksort($nodes);

        return $nodes;
    }
}
