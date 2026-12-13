<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use App\Providers\BillingServiceProvider;
use App\Providers\HorizonServiceProvider;
use App\Providers\IntegrationsServiceProvider;
use App\Providers\RuntimeServiceProvider;
use App\Providers\TriggersServiceProvider;
use App\Providers\WorkflowsServiceProvider;

return [
    AppServiceProvider::class,
    BillingServiceProvider::class,
    IntegrationsServiceProvider::class,
    TriggersServiceProvider::class,
    RuntimeServiceProvider::class,
    WorkflowsServiceProvider::class,
    HorizonServiceProvider::class,
];
