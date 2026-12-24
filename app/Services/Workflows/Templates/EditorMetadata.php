<?php

declare(strict_types=1);

namespace App\Services\Workflows\Templates;

/** The canvas keeps which fields are wired to earlier steps inside a step's settings; the engine never reads it. */
final class EditorMetadata
{
    public const string KEY = '__editorInputs';

    /**
     * Remove it before settings are templated, scanned for secrets, or run.
     *
     * @param  array<string, mixed>  $config
     *
     * @return array<string, mixed>
     */
    public static function strip(array $config): array
    {
        unset($config[self::KEY]);

        return $config;
    }
}
