<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use App\Providers\BillingServiceProvider;
use App\Providers\HorizonServiceProvider;
use App\Providers\IntegrationsServiceProvider;

return [
    AppServiceProvider::class,
    BillingServiceProvider::class,
    IntegrationsServiceProvider::class,
    HorizonServiceProvider::class,
];
