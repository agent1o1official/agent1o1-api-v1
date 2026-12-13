<?php

declare(strict_types=1);

namespace App\Services\Admin\Pricing;

use App\Models\Admin\SuperAdmin;
use App\Models\Billing\CreditPackDefinition;
use App\Services\Admin\Audit\AdminAudit;

/** Make, change and retire the credit packs on sale; checkout prices them inline, so no gateway sync is needed. */
final readonly class PackCatalog
{
    public function __construct(private AdminAudit $audit) {}

    /**
     * Make a pack.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(SuperAdmin $actor, array $data): CreditPackDefinition
    {
        $pack = CreditPackDefinition::query()->create($data);
        $this->audit->record($actor, 'pricing.pack.created', $pack, null, $pack->only(['key', 'label', 'credits', 'price_cents']));

        return $pack;
    }

    /**
     * Change a pack.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(SuperAdmin $actor, CreditPackDefinition $pack, array $data): CreditPackDefinition
    {
        $original = $pack->getAttributes();
        $pack->update($data);
        $this->audit->recordChanges($actor, 'pricing.pack.updated', $pack, $original);

        return $pack;
    }

    /** Take a pack off sale; bought packs are untouched. */
    public function retire(SuperAdmin $actor, CreditPackDefinition $pack): void
    {
        $pack->update(['is_active' => false]);
        $this->audit->record($actor, 'pricing.pack.retired', $pack, ['is_active' => true], ['is_active' => false]);
    }
}
