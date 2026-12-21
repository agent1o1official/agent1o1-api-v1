<?php

declare(strict_types=1);

namespace App\Actions\Templates;

use App\Models\Templates\Template;
use App\Models\Templates\TemplateCollectionItem;
use Illuminate\Support\Facades\DB;

/** Delete a template and take it out of every collection that listed it. */
final readonly class DeleteTemplate
{
    /** Delete it. */
    public function handle(Template $template): void
    {
        DB::transaction(function () use ($template): void {
            TemplateCollectionItem::query()->where('template_id', $template->id)->delete();
            $template->delete();
        });
    }
}
