<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Actions\Notifications\SendNotification;
use App\Enums\Billing\CreditGrantSource;
use App\Enums\Billing\CreditPackStatus;
use App\Models\Billing\CreditPack;
use App\Notifications\Billing\CreditPackPurchased;
use App\Services\Billing\Credits\CreditWallet;
use Illuminate\Support\Facades\DB;

/** Give a paid credit pack's credits to its workspace. */
final readonly class ActivateCreditPack
{
    public function __construct(
        private CreditWallet $wallet,
        private SendNotification $sendNotification,
    ) {}

    /** Add the credits as a top-up that never expires; doing it twice adds them once. */
    public function handle(CreditPack $pack): void
    {
        if ($pack->status === CreditPackStatus::Active) {
            return;
        }

        DB::transaction(function () use ($pack): void {
            $this->wallet->grant($pack->workspace, CreditGrantSource::Topup, $pack->credits_amount, [
                'idempotency_key' => "pack:{$pack->id}",
                'reference' => $pack,
                'payment_reference' => $pack->payment_reference,
                'granted_by' => $pack->purchased_by,
                'reason' => "Credit pack: {$pack->pack_key}",
            ]);

            $pack->update(['status' => CreditPackStatus::Active, 'purchased_at' => now()]);
        });

        $this->sendNotification->handle($pack->workspace->ownersAndAdmins(), new CreditPackPurchased($pack->workspace, $pack->credits_amount));
    }
}
