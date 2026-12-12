<?php

declare(strict_types=1);

namespace App\Contracts\Integrations;

use App\Services\Integrations\Options\NodeOptionsPage;
use App\Services\Integrations\Options\NodeOptionsQuery;

/** Load the choices of a node setting from an app, such as Slack channels or Sheets tabs. */
interface OptionsSource
{
    /**
     * Get the sources it loads, the names fields give in Field::dynamic().
     *
     * @return list<string>
     */
    public function sources(): array;

    /** Load one page of choices. */
    public function load(string $source, NodeOptionsQuery $query): NodeOptionsPage;
}
