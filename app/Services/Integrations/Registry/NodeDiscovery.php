<?php

declare(strict_types=1);

namespace App\Services\Integrations\Registry;

use App\Contracts\Integrations\ChecksAccount;
use App\Contracts\Integrations\Node;
use App\Contracts\Integrations\OptionsSource;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use ReflectionClass;
use RuntimeException;

/**
 * Find every node, options source and account check under the Integrations folders.
 *
 * `php artisan optimize` writes what it finds to a cache file, so production never scans.
 */
final class NodeDiscovery
{
    /** @var ?array{nodes: array<string, class-string<Node>>, options: array<string, class-string<OptionsSource>>, checks: array<string, class-string<ChecksAccount>>} */
    private ?array $manifest = null;

    public function __construct(
        private readonly Filesystem $files,
    ) {}

    /** Get the cache file's path. */
    public static function cachePath(): string
    {
        return app()->bootstrapPath('cache/nodes.json');
    }

    /**
     * Get every node type, mapped to its class.
     *
     * @return array<string, class-string<Node>>
     */
    public function nodes(): array
    {
        return $this->manifest()['nodes'];
    }

    /**
     * Get every options source name, mapped to the class that loads it.
     *
     * @return array<string, class-string<OptionsSource>>
     */
    public function optionSources(): array
    {
        return $this->manifest()['options'];
    }

    /**
     * Get every app's account check, by the app's key.
     *
     * @return array<string, class-string<ChecksAccount>>
     */
    public function accountChecks(): array
    {
        return $this->manifest()['checks'];
    }

    /**
     * Scan the folders.
     *
     * @return array{nodes: array<string, class-string<Node>>, options: array<string, class-string<OptionsSource>>, checks: array<string, class-string<ChecksAccount>>}
     *
     * @throws RuntimeException when two classes claim one node type or options source
     */
    public function discover(): array
    {
        $nodes = [];
        $options = [];
        $checks = [];

        foreach ($this->classes() as $class) {
            if (is_subclass_of($class, Node::class)) {
                $attribute = AsNode::of($class) ?? throw new RuntimeException("Node [{$class}] has no AsNode attribute.");

                if (isset($nodes[$attribute->type])) {
                    throw new RuntimeException("Nodes [{$nodes[$attribute->type]}] and [{$class}] both claim type [{$attribute->type}].");
                }

                $nodes[$attribute->type] = $class;
            }

            if (is_subclass_of($class, ChecksAccount::class)) {
                $check = resolve($class);

                foreach ($check instanceof ChecksAccount ? $check->connectors() : [] as $connector) {
                    if (isset($checks[$connector])) {
                        throw new RuntimeException("App [{$connector}] is checked by both [{$checks[$connector]}] and [{$class}].");
                    }

                    $checks[$connector] = $class;
                }
            }

            if (is_subclass_of($class, OptionsSource::class)) {
                $source = resolve($class);

                foreach ($source instanceof OptionsSource ? $source->sources() : [] as $name) {
                    if (isset($options[$name])) {
                        throw new RuntimeException("Options source [{$name}] is loaded by both [{$options[$name]}] and [{$class}].");
                    }

                    $options[$name] = $class;
                }
            }
        }

        ksort($nodes);
        ksort($options);
        ksort($checks);

        return ['nodes' => $nodes, 'options' => $options, 'checks' => $checks];
    }

    /**
     * Get what was found, from the cache file when there is one.
     *
     * @return array{nodes: array<string, class-string<Node>>, options: array<string, class-string<OptionsSource>>, checks: array<string, class-string<ChecksAccount>>}
     */
    private function manifest(): array
    {
        if ($this->manifest !== null) {
            return $this->manifest;
        }

        if (! $this->files->exists(self::cachePath())) {
            return $this->manifest = $this->discover();
        }

        $cached = $this->files->json(self::cachePath());
        $nodes = [];
        $options = [];
        $checks = [];

        foreach (is_array($cached['nodes'] ?? null) ? $cached['nodes'] : [] as $type => $class) {
            if (is_string($class) && is_subclass_of($class, Node::class)) {
                $nodes[(string) $type] = $class;
            }
        }

        foreach (is_array($cached['options'] ?? null) ? $cached['options'] : [] as $name => $class) {
            if (is_string($class) && is_subclass_of($class, OptionsSource::class)) {
                $options[(string) $name] = $class;
            }
        }

        foreach (is_array($cached['checks'] ?? null) ? $cached['checks'] : [] as $connector => $class) {
            if (is_string($class) && is_subclass_of($class, ChecksAccount::class)) {
                $checks[(string) $connector] = $class;
            }
        }

        return $this->manifest = ['nodes' => $nodes, 'options' => $options, 'checks' => $checks];
    }

    /**
     * Get the concrete classes in the Integrations folders.
     *
     * @return list<class-string>
     */
    private function classes(): array
    {
        $classes = [];

        foreach ([app_path('Services/Integrations/Nodes'), app_path('Services/Integrations/Apps')] as $directory) {
            if (! $this->files->isDirectory($directory)) {
                continue;
            }

            foreach ($this->files->allFiles($directory) as $file) {
                $class = 'App\\'.Str::of($file->getRealPath())->after(realpath(app_path()).DIRECTORY_SEPARATOR)->beforeLast('.php')->replace(DIRECTORY_SEPARATOR, '\\')->toString();

                if (class_exists($class) && ! new ReflectionClass($class)->isAbstract()) {
                    $classes[] = $class;
                }
            }
        }

        return $classes;
    }
}
