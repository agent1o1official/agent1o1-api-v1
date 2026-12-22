<?php

declare(strict_types=1);

/*
| The functions and vendors the Apps panel files apps under, in order. Created
| once; after that the Super Admin catalogue owns them.
*/

return [
    'functions' => [
        ['slug' => 'email', 'label' => 'Email'],
        ['slug' => 'messaging', 'label' => 'Messaging'],
        ['slug' => 'marketing', 'label' => 'Marketing'],
        ['slug' => 'analytics', 'label' => 'Analytics'],
        ['slug' => 'productivity', 'label' => 'Productivity'],
        ['slug' => 'storage', 'label' => 'Storage'],
        ['slug' => 'forms', 'label' => 'Forms & Surveys'],
        ['slug' => 'media', 'label' => 'Media'],
        ['slug' => 'crm-sales', 'label' => 'CRM & Sales'],
        ['slug' => 'support', 'label' => 'Support'],
        ['slug' => 'finance-payments', 'label' => 'Finance & Payments'],
        ['slug' => 'project-management', 'label' => 'Project management'],
        ['slug' => 'developer', 'label' => 'Developer'],
        ['slug' => 'commerce', 'label' => 'Commerce'],
        ['slug' => 'cloud-hosting', 'label' => 'Cloud & Hosting'],
        ['slug' => 'cms-website', 'label' => 'CMS & Website'],
    ],
    'vendors' => [
        ['slug' => 'google', 'label' => 'Google'],
        ['slug' => 'zoho', 'label' => 'Zoho'],
        ['slug' => 'microsoft', 'label' => 'Microsoft'],
        ['slug' => 'atlassian', 'label' => 'Atlassian'],
    ],
];
