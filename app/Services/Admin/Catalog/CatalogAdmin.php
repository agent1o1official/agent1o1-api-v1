<?php

declare(strict_types=1);

namespace App\Services\Admin\Catalog;

use App\Models\Admin\SuperAdmin;
use App\Models\Templates\Template;
use App\Services\Admin\Audit\AdminAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Switch catalogue items on and off and curate them: connectors, app categories, custom nodes and platform templates; nothing is lost, and every change is audited with its reason. */
final readonly class CatalogAdmin
{
    public function __construct(private AdminAudit $audit) {}

    /**
     * Change some of an item's fields, auditing what changed.
     *
     * @template T of Model
     *
     * @param  T  $item
     * @param  array<string, mixed>  $data
     *
     * @return T
     */
    public function change(SuperAdmin $actor, Model $item, array $data, string $action, ?string $reason = null): Model
    {
        $original = $item->getAttributes();
        $item->fill($data);

        if (method_exists($item, 'markDirtyAsAdminEdited')) {
            $item->markDirtyAsAdminEdited();
        }

        $item->save();
        $this->audit->recordChanges($actor, $action, $item, $original, $reason);

        return $item;
    }

    /** Offer a workspace's template to everyone, as a platform copy without private keys, which the snapshot already left out. */
    public function publish(SuperAdmin $actor, Template $template, string $reason): Template
    {
        $copy = $template->replicate(['workspace_id', 'usage_count', 'created_by']);
        $copy->forceFill(['workspace_id' => null, 'slug' => Str::limit($template->slug, 60, '').'-'.Str::lower(Str::random(5)), 'usage_count' => 0, 'source_type' => $template->getMorphClass(), 'source_id' => $template->id])->save();
        $this->audit->record($actor, 'catalog.template.published', $copy, null, ['from_template_id' => $template->id, 'type' => $copy->getAttribute('type')], $reason);

        return $copy;
    }

    /** Hide a platform template from everyone; it can be shown again. */
    public function unpublish(SuperAdmin $actor, Template $template, string $reason): void
    {
        if ($template->workspace_id !== null || $template->hidden_at !== null) {
            return;
        }

        $template->forceFill(['hidden_at' => now()])->save();
        $this->audit->record($actor, 'catalog.template.unpublished', $template, null, null, $reason);
    }

    /** Show a hidden platform template to everyone again. */
    public function republish(SuperAdmin $actor, Template $template, string $reason): Template
    {
        if ($template->workspace_id === null && $template->hidden_at !== null) {
            $template->forceFill(['hidden_at' => null])->save();
            $this->audit->record($actor, 'catalog.template.republished', $template, null, null, $reason);
        }

        return $template;
    }
}
