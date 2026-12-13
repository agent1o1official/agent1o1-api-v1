<?php

declare(strict_types=1);

namespace App\Services\Orb\Decisions;

use App\Enums\Integrations\ActionEffect;
use App\Enums\Orb\ActionCategory;

/**
 * Tell from an action's name and effect whether it pays, buys, deletes, creates an account, trades or moves money.
 *
 * It errs towards a category: a wrong guess only means the member is asked.
 */
final readonly class ActionClassifier
{
    private const array PAYMENT = ['pay', 'payment', 'paypal', 'charge', 'refund'];

    private const array PURCHASE = ['purchase', 'buy', 'order', 'checkout', 'subscribe'];

    private const array DELETION = ['delete', 'destroy', 'purge', 'erase'];

    private const array SIGNUP = ['signup', 'register'];

    private const array ACCOUNT = ['account', 'user', 'profile'];

    private const array TRADING = ['trade', 'trading', 'securities', 'brokerage'];

    private const array SECURITY = ['stock', 'stocks', 'share', 'shares', 'crypto', 'etf', 'option', 'options'];

    private const array MONEY = ['funds', 'money', 'bank', 'balance'];

    private const array MONEY_MOVES = ['wire', 'ach', 'payout', 'payouts'];

    /**
     * Get the categories an action falls in.
     *
     * @return list<ActionCategory>
     */
    public function categories(string $tool, ?ActionEffect $effect = null): array
    {
        $words = array_values(array_filter(preg_split('/[^a-z0-9]+/', mb_strtolower($tool)) ?: []));
        $has = fn (array $list): bool => $this->has($words, $list);
        $categories = [];

        if ($has(self::TRADING) || ($has(['buy', 'sell']) && $has(self::SECURITY))) {
            $categories[] = ActionCategory::Trading;
        }

        if ($has(self::MONEY_MOVES) || ($has(['transfer', 'move', 'send']) && $has(self::MONEY))) {
            $categories[] = ActionCategory::MoneyTransfer;
        }

        if ($has(self::PAYMENT)) {
            $categories[] = ActionCategory::Payment;
        }

        if ($has(self::PURCHASE)) {
            $categories[] = ActionCategory::Purchase;
        }

        if ($has(self::DELETION) || $effect === ActionEffect::Destructive) {
            $categories[] = ActionCategory::Deletion;
        }

        if ($has(self::SIGNUP) || ($has(['create', 'open', 'new']) && $has(self::ACCOUNT))) {
            $categories[] = ActionCategory::AccountCreation;
        }

        return $categories;
    }

    /**
     * Determine whether any word is one of the stems, or starts with one of the longer ones.
     *
     * @param  list<string>  $words
     * @param  array<mixed>  $stems
     */
    private function has(array $words, array $stems): bool
    {
        foreach ($words as $word) {
            foreach ($stems as $stem) {
                if (is_string($stem) && ($word === $stem || (mb_strlen($stem) > 3 && str_starts_with($word, $stem)))) {
                    return true;
                }
            }
        }

        return false;
    }
}
