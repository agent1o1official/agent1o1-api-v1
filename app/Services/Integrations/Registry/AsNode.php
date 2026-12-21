<?php

declare(strict_types=1);

namespace App\Services\Integrations\Registry;

use Attribute;
use ReflectionClass;

/**
 * Mark a class as a node, with the type saved in workflows and the category it is listed under.
 *
 * A type never changes once released: saved workflows refer to it. A retired
 * one is marked not listed, so it is no longer offered but saved workflows
 * that hold it still render.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class AsNode
{
    public function __construct(
        public string $type,
        public string $category,
        public ?string $icon = null,
        public bool $listed = true,
    ) {}

    /**
     * Get the attribute a class carries, if any.
     *
     * @param  class-string  $class
     */
    public static function of(string $class): ?self
    {
        $attributes = new ReflectionClass($class)->getAttributes(self::class);

        return $attributes === [] ? null : $attributes[0]->newInstance();
    }
}
