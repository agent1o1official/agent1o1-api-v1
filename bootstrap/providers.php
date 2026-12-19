<?php

declare(strict_types=1);

use App\Providers\AdminServiceProvider;
use App\Providers\AgentsServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\BillingServiceProvider;
use App\Providers\ChannelsServiceProvider;
use App\Providers\HorizonServiceProvider;
use App\Providers\IntegrationsServiceProvider;
use App\Providers\OrbServiceProvider;
use App\Providers\PagesServiceProvider;
use App\Providers\RuntimeServiceProvider;
use App\Providers\TriggersServiceProvider;
use App\Providers\WorkflowsServiceProvider;

return [
    AppServiceProvider::class,
    BillingServiceProvider::class,
    IntegrationsServiceProvider::class,
    ChannelsServiceProvider::class,
    TriggersServiceProvider::class,
    RuntimeServiceProvider::class,
    WorkflowsServiceProvider::class,
    OrbServiceProvider::class,
    AgentsServiceProvider::class,
    PagesServiceProvider::class,
    AdminServiceProvider::class,
    HorizonServiceProvider::class,
];
