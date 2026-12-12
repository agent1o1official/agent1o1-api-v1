<?php

declare(strict_types=1);

namespace App\Data\Triggers;

use App\Enums\Triggers\TriggerType;
use App\Services\Integrations\Nodes\Cast;

/** A catalogue entry for the trigger picker: a common schedule, or a provider webhook with its signature scheme and how a redelivery is recognised. */
final readonly class TriggerPreset
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        public string $key,
        public string $category,
        public string $name,
        public TriggerType $type,
        public ?string $description = null,
        public ?string $signatureScheme = null,
        public ?string $dedupeHeader = null,
        public ?string $dedupePayloadPath = null,
        public array $config = [],
    ) {}

    /**
     * Get every preset, in catalogue order.
     *
     * @return list<self>
     */
    public static function all(): array
    {
        $presets = [];

        foreach (config()->array('triggers.presets') as $preset) {
            if (! is_array($preset)) {
                continue;
            }

            $presets[] = new self(
                key: is_string($preset['key'] ?? null) ? $preset['key'] : '',
                category: is_string($preset['category'] ?? null) ? $preset['category'] : '',
                name: is_string($preset['name'] ?? null) ? $preset['name'] : '',
                type: TriggerType::from(is_string($preset['type'] ?? null) ? $preset['type'] : 'webhook'),
                description: is_string($preset['description'] ?? null) ? $preset['description'] : null,
                signatureScheme: is_string($preset['signature_scheme'] ?? null) ? $preset['signature_scheme'] : null,
                dedupeHeader: is_string($preset['dedupe_header'] ?? null) ? $preset['dedupe_header'] : null,
                dedupePayloadPath: is_string($preset['dedupe_payload_path'] ?? null) ? $preset['dedupe_payload_path'] : null,
                config: Cast::array($preset['config'] ?? []),
            );
        }

        return $presets;
    }

    /** Find a preset by its key. */
    public static function find(string $key): ?self
    {
        foreach (self::all() as $preset) {
            if ($preset->key === $key) {
                return $preset;
            }
        }

        return null;
    }

    /**
     * Get it as the catalogue shows it.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'category' => $this->category,
            'name' => $this->name,
            'description' => $this->description,
            'type' => $this->type->value,
            'signature_scheme' => $this->signatureScheme,
            'config' => $this->config,
        ];
    }
}
