<?php

declare(strict_types=1);

namespace App\Data\Orb;

use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;

/** An app Orb could work in for a member, with the account it would use there, if they have one. */
final readonly class OrbApp
{
    public function __construct(
        public Connector $connector,
        public ?ConnectorCredential $account,
    ) {}
}
