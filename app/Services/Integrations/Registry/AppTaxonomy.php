<?php

declare(strict_types=1);

namespace App\Services\Integrations\Registry;

use App\Models\Integrations\CatalogFunction;
use App\Models\Integrations\CatalogVendor;
use Illuminate\Container\Attributes\Scoped;

/** Name the functions and vendor an app is filed under; both lists are read once per request. */
#[Scoped]
final class AppTaxonomy
{
    /** @var ?array<string, array{slug: string, label: string, order: int}> */
    private ?array $functions = null;

    /** @var ?array<string, array{slug: string, label: string}> */
    private ?array $vendors = null;

    /**
     * Name an app's functions, in their order, and its vendor; one the catalogue no longer has is left out.
     *
     * @param  list<string>  $functionSlugs
     *
     * @return array{functions: list<array{slug: string, label: string, order: int}>, vendor: ?array{slug: string, label: string}}
     */
    public function of(array $functionSlugs, ?string $vendorSlug): array
    {
        $functions = [];

        foreach ($functionSlugs as $slug) {
            if (isset($this->functions()[$slug])) {
                $functions[] = $this->functions()[$slug];
            }
        }

        return [
            'functions' => $functions,
            'vendor' => $vendorSlug === null ? null : $this->vendors()[$vendorSlug] ?? null,
        ];
    }

    /**
     * Get every function, by slug.
     *
     * @return array<string, array{slug: string, label: string, order: int}>
     */
    private function functions(): array
    {
        return $this->functions ??= CatalogFunction::query()->get()
            ->mapWithKeys(fn (CatalogFunction $function): array => [$function->slug => ['slug' => $function->slug, 'label' => $function->label, 'order' => $function->sort_order]])
            ->all();
    }

    /**
     * Get every vendor, by slug.
     *
     * @return array<string, array{slug: string, label: string}>
     */
    private function vendors(): array
    {
        return $this->vendors ??= CatalogVendor::query()->get()
            ->mapWithKeys(fn (CatalogVendor $vendor): array => [$vendor->slug => ['slug' => $vendor->slug, 'label' => $vendor->label]])
            ->all();
    }
}
