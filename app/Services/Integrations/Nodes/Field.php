<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes;

use Illuminate\Support\Str;

/**
 * Build the JSON schema of one node setting, with the hints the builder uses to draw it.
 *
 * The x-* keys tell the frontend which widget to show.
 */
final class Field
{
    /**
     * A one-line text box.
     *
     * @return array<string, mixed>
     */
    public static function text(string $title, ?string $description = null, ?string $placeholder = null): array
    {
        return self::make(['type' => 'string', 'x-widget' => 'text'], $title, $description, $placeholder);
    }

    /**
     * A multi-line text box.
     *
     * @return array<string, mixed>
     */
    public static function textarea(string $title, ?string $description = null, ?string $placeholder = null): array
    {
        return self::make(['type' => 'string', 'x-widget' => 'textarea'], $title, $description, $placeholder);
    }

    /**
     * A box for one or more email addresses.
     *
     * @return array<string, mixed>
     */
    public static function emails(string $title, ?string $description = null, ?string $placeholder = 'name@example.com'): array
    {
        return self::make(['type' => 'string', 'x-widget' => 'emails'], $title, $description ?? 'Separate multiple addresses with commas.', $placeholder);
    }

    /**
     * A date and time picker.
     *
     * @return array<string, mixed>
     */
    public static function datetime(string $title, ?string $description = null): array
    {
        return self::make(['type' => 'string', 'format' => 'date-time', 'x-widget' => 'datetime'], $title, $description, '2026-01-31T09:00:00Z');
    }

    /**
     * A whole number, with an optional default and bounds.
     *
     * @return array<string, mixed>
     */
    public static function integer(string $title, ?string $description = null, ?int $default = null, ?int $minimum = null, ?int $maximum = null): array
    {
        return self::withoutNulls(self::make(['type' => 'integer', 'x-widget' => 'number', 'default' => $default, 'minimum' => $minimum, 'maximum' => $maximum], $title, $description));
    }

    /**
     * An on and off switch.
     *
     * @return array<string, mixed>
     */
    public static function boolean(string $title, ?string $description = null, bool $default = false): array
    {
        return self::make(['type' => 'boolean', 'x-widget' => 'toggle', 'default' => $default], $title, $description);
    }

    /**
     * A fixed list to choose from: values, or values keyed to their labels.
     *
     * @param  array<array-key, string>  $choices
     *
     * @return array<string, mixed>
     */
    public static function select(string $title, array $choices, ?string $description = null, ?string $default = null): array
    {
        $labels = [];

        foreach ($choices as $value => $label) {
            $labels[array_is_list($choices) ? $label : (string) $value] = array_is_list($choices) ? Str::headline($label) : $label;
        }

        return self::withoutNulls(self::make([
            'type' => 'string',
            'enum' => array_map(strval(...), array_keys($labels)),
            'x-enum-labels' => $labels,
            'x-widget' => 'select',
            'default' => $default,
        ], $title, $description));
    }

    /**
     * A list loaded from the app, such as Slack channels, that can depend on other settings.
     *
     * @param  list<string>  $dependsOn
     * @param  list<string>  $uses
     *
     * @return array<string, mixed>
     */
    public static function dynamic(string $title, string $source, ?string $description = null, ?string $placeholder = null, array $dependsOn = [], bool $multiple = false, bool $allowCustom = true, string $type = 'string', array $uses = []): array
    {
        $field = self::make([
            'type' => $type,
            'x-widget' => 'select',
            'x-options' => [
                'source' => $source,
                'depends_on' => $dependsOn,
                'uses' => $uses,
                'multiple' => $multiple,
                'searchable' => true,
                'allow_custom' => $allowCustom,
            ],
        ], $title, $description, $placeholder);

        return $type === 'array' ? [...$field, 'items' => ['type' => 'string']] : $field;
    }

    /**
     * A list of text values.
     *
     * @return array<string, mixed>
     */
    public static function list(string $title, ?string $description = null, ?string $placeholder = null): array
    {
        return self::make(['type' => 'array', 'items' => ['type' => 'string'], 'x-widget' => 'list'], $title, $description, $placeholder);
    }

    /**
     * A JSON editor.
     *
     * @param  array<string, mixed>  $extra
     *
     * @return array<string, mixed>
     */
    public static function json(string $title, ?string $description = null, string $type = 'object', array $extra = []): array
    {
        return self::make(['type' => $type, 'x-widget' => 'json', ...$extra], $title, $description);
    }

    /**
     * Rows of keys and values, such as headers.
     *
     * @return array<string, mixed>
     */
    public static function keyValue(string $title, ?string $description = null): array
    {
        return self::make(['type' => 'object', 'x-widget' => 'key-value'], $title, $description);
    }

    /**
     * A picker of the workspace's connected accounts for an app.
     *
     * @return array<string, mixed>
     */
    public static function credential(string $connectorKey): array
    {
        return self::make(
            ['type' => 'string', 'x-widget' => 'credential', 'x-connector' => $connectorKey],
            'Account',
            'The connected account to use. Leave empty to use your default account.',
        );
    }

    /**
     * A setting kept for old workflows but not shown.
     *
     * @return array<string, mixed>
     */
    public static function hidden(?string $description = null, string $type = 'string'): array
    {
        return self::withoutNulls(['type' => $type, 'description' => $description, 'x-hidden' => true]);
    }

    /**
     * Show a field under "Advanced".
     *
     * @param  array<string, mixed>  $field
     *
     * @return array<string, mixed>
     */
    public static function advanced(array $field): array
    {
        return [...$field, 'x-advanced' => true];
    }

    /**
     * Put the title, description and placeholder before the widget keys.
     *
     * @param  array<string, mixed>  $base
     *
     * @return array<string, mixed>
     */
    private static function make(array $base, string $title, ?string $description = null, ?string $placeholder = null): array
    {
        return [
            'type' => $base['type'],
            'title' => $title,
            ...$description === null ? [] : ['description' => $description],
            ...$placeholder === null ? [] : ['x-placeholder' => $placeholder],
            ...$base,
        ];
    }

    /**
     * Drop the keys left empty.
     *
     * @param  array<string, mixed>  $field
     *
     * @return array<string, mixed>
     */
    private static function withoutNulls(array $field): array
    {
        return array_filter($field, fn (mixed $value): bool => $value !== null);
    }
}
