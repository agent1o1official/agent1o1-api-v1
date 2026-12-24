<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Stripe\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'stripe_delete_coupon', category: 'stripe')]
class StripeDeleteCouponNode extends AbstractStripeNode
{
    public function name(): string
    {
        return 'Stripe: Delete Coupon';
    }

    public function description(): string
    {
        return 'Deletes a coupon so it can\'t be used again. Customers who already have it keep it.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['coupon_id'],
            'properties' => [
                ...$this->credentialFields(),
                'coupon_id' => Field::dynamic('Coupon', 'stripe.coupons', null, 'SUMMER20'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $coupon = $this->requiredString($config, 'coupon_id', 'The coupon');

        if (preg_match('/^[A-Za-z0-9_-]{1,100}$/', $coupon) !== 1) {
            throw new InvalidArgumentException("\"{$coupon}\" is not a Stripe coupon id.");
        }

        $result = $this->stripe($context, $config, 'DELETE', "/coupons/{$coupon}");

        return ['deleted' => (bool) ($result['deleted'] ?? false), 'coupon_id' => $coupon];
    }
}
