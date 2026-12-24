<?php

declare(strict_types=1);

namespace App\Events\Integrations;

use App\Models\Integrations\ConnectorCredential;
use Illuminate\Foundation\Events\Dispatchable;

/** Someone connected an app account. */
final readonly class AccountConnected
{
    use Dispatchable;

    public function __construct(public ConnectorCredential $account) {}
}
