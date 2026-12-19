<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Read-Only Maintenance
    |--------------------------------------------------------------------------
    |
    | While a published maintenance notice that blocks writes is open, member
    | requests that change something get a 503. These paths stay open:
    | sign-in, webhooks from payment gateways, apps and channels, and the
    | admin panel.
    |
    */

    'maintenance' => [
        'allow' => ['api/v1/auth/*', 'api/hooks/*', 'api/*/webhook', 'api/broadcasting/auth', 'api/super-admin/*'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Changelog Areas
    |--------------------------------------------------------------------------
    |
    | The parts of the product a changelog entry can be filed under, so
    | readers can filter what changed in the part they use.
    |
    */

    'changelog_areas' => ['orb', 'agents', 'workflows', 'pages', 'templates', 'integrations', 'channels', 'billing', 'workspace', 'api', 'mobile'],

];
