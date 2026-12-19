<?php

declare(strict_types=1);

namespace App\Services\Admin\Pricing;

use App\Exceptions\Admin\AdminRefused;
use App\Models\Admin\SuperAdmin;
use App\Models\Billing\CreditPackDefinition;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Integrations\Nodes\Cast;

/** Make, change and retire the credit packs on sale; checkout prices them inline, so no gateway sync is needed. */
final readonly class PackCatalog
{
    public function __construct(private AdminAudit $audit, private MarginFloor $marginFloor) {}

    /**
     * Make a pack.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AdminRefused
     */
    public function create(SuperAdmin $actor, array $data): CreditPackDefinition
    {
        $this->marginFloor->guardPack(Cast::string($data['key'] ?? ''), Cast::int($data['price_cents'] ?? 0), Cast::int($data['credits'] ?? 0));
        $pack = CreditPackDefinition::query()->create($data);
        $this->audit->record($actor, 'pricing.pack.created', $pack, null, $pack->only(['key', 'label', 'credits', 'price_cents']));

        return $pack;
    }

    /**
     * Change a pack.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AdminRefused
     */
    public function update(SuperAdmin $actor, CreditPackDefinition $pack, array $data): CreditPackDefinition
    {
        $this->marginFloor->guardPack($pack->key, array_key_exists('price_cents', $data) ? Cast::int($data['price_cents']) : $pack->price_cents, array_key_exists('credits', $data) ? Cast::int($data['credits']) : $pack->credits);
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
