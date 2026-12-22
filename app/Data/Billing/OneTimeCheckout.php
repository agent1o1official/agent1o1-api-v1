<?php

declare(strict_types=1);

namespace App\Data\Billing;

use App\Enums\Billing\OneTimePurchase;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;

/** A request to take one payment, for a credit pack or a lifetime plan. */
final readonly class OneTimeCheckout
{
    public function __construct(
        public Workspace $workspace,
        public OneTimePurchase $purchase,
        public string $purchaseId,
        public string $description,
        public int $amountCents,
        public ?User $buyer,
        public string $successUrl,
        public string $cancelUrl,
        public ?string $gatewayPriceId = null,
        public bool $allowPromotionCodes = false,
        public ?string $orderId = null,
    ) {}

    /**
     * Get what the payment carries so its webhook can find the purchase.
     *
     * @return array{type: string, purchase_id: string, workspace_id: string}
     */
    public function metadata(): array
    {
        return ['type' => $this->purchase->value, 'purchase_id' => $this->purchaseId, 'workspace_id' => $this->workspace->id];
    }
}
