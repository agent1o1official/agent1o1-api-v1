<?php

declare(strict_types=1);

return [

    'linked_destination' => env('CHANNELS_LINKED_DESTINATION'),

    'email' => [
        'inbound_domain' => env('CHANNELS_EMAIL_INBOUND_DOMAIN'),
        'inbound_token' => env('CHANNELS_EMAIL_INBOUND_TOKEN'),
    ],

    'slack' => [
        'client_id' => env('CHANNELS_SLACK_CLIENT_ID'),
        'client_secret' => env('CHANNELS_SLACK_CLIENT_SECRET'),
        'signing_secret' => env('CHANNELS_SLACK_SIGNING_SECRET'),
        'scopes' => 'app_mentions:read,channels:history,chat:write,groups:history,im:history,im:read,im:write,mpim:history,users:read,users:read.email',
    ],

];
