<?php

declare(strict_types=1);

namespace App\Data\Ai;

use App\Enums\Ai\ModelPriceStatus;

/** A model's price in dollars per million tokens, with the version it came from. */
final readonly class ModelRates
{
    public function __construct(
        public float $input,
        public float $output,
        public ?float $cacheRead = null,
        public ?float $cacheWrite = null,
        public ?int $longContextThreshold = null,
        public ?float $longInput = null,
        public ?float $longOutput = null,
        public ModelPriceStatus $status = ModelPriceStatus::Unverified,
        public ?string $versionId = null,
    ) {}

    /**
     * Get the rates a call pays at its length: past the long-context threshold, the long rates, with cache rates scaled alike.
     */
    public function forInputTokens(int $inputTokens): self
    {
        if ($this->longContextThreshold === null || $this->longContextThreshold <= 0 || $inputTokens <= $this->longContextThreshold) {
            return $this;
        }

        $scale = fn (?float $rate): ?float => $rate === null || $this->longInput === null || $this->input <= 0 ? $rate : $rate * $this->longInput / $this->input;

        return new self($this->longInput ?? $this->input, $this->longOutput ?? $this->output, $scale($this->cacheRead), $scale($this->cacheWrite), status: $this->status, versionId: $this->versionId);
    }
}
