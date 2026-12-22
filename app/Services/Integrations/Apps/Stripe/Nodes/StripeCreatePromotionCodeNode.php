<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Stripe\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use Illuminate\Support\Facades\Date;
use InvalidArgumentException;

#[AsNode(type: 'stripe_create_promotion_code', category: 'stripe')]
class StripeCreatePromotionCodeNode extends AbstractStripeNode
{
    public function name(): string
    {
        return 'Stripe: Create Promotion Code';
    }

    public function description(): string
    {
        return 'Makes a code customers can type in to get a coupon.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['coupon_id'],
            'properties' => [
                ...$this->credentialFields(),
                'coupon_id' => Field::dynamic('Coupon', 'stripe.coupons', null, 'SUMMER20'),
                'code' => Field::text('Code', 'What the customer types. Leave empty and Stripe makes one.', 'SUMMER20'),
                'max_redemptions' => Field::integer('Most uses', null, null, 1),
                'expires_at' => Field::datetime('Expires'),
                'first_time_transaction' => Field::advanced(Field::boolean('First purchase only', 'Only for customers who have never paid.')),
                'metadata' => Field::advanced(Field::keyValue('Metadata', 'Your own notes on the record, such as an order id.')),
                'idempotency_key' => $this->idempotencyField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $code = trim(Cast::string($config['code'] ?? ''));

        if ($code !== '' && preg_match('/^[A-Za-z0-9]{3,500}$/', $code) !== 1) {
            throw new InvalidArgumentException('A code is letters and numbers only, at least three.');
        }

        $first = filter_var($config['first_time_transaction'] ?? false, FILTER_VALIDATE_BOOLEAN);

        return $this->stripe($context, $config, 'POST', '/promotion_codes', [
            'coupon' => $this->requiredString($config, 'coupon_id', 'The coupon'),
            'code' => $code !== '' ? $code : null,
            'max_redemptions' => filled($config['max_redemptions'] ?? null) ? $this->amount($config, 'max_redemptions', 'The most uses') : null,
            'expires_at' => filled($config['expires_at'] ?? null) ? Date::parse(Cast::string($config['expires_at']))->getTimestamp() : null,
            'restrictions' => $first ? ['first_time_transaction' => true] : null,
            'metadata' => $this->metadata($config),
        ], $this->idempotencyKey($context, $config));
    }

    /**
     * Promotion codes name their coupon `coupon` in this version; an account on a
     * newer one would need a different request, so the call says which it means.
     */
    protected function apiVersion(): ?string
    {
        return '2024-06-20';
    }
}
