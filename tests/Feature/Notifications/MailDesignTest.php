<?php

declare(strict_types=1);

use App\Notifications\Admin\SecurityAlert;

it('draws every email in the brand design, with its logo, support address and why it was sent', function (): void {
    config()->set('mail.brand.logo_url', 'https://api.example.test/brand/mail/logo.png');

    $html = (string) new SecurityAlert('test', 'Test alert', ['rule' => 'provider_paused'])->toMail(new stdClass)->salutation('You get this because you run the platform.')->render();

    expect($html)->toContain('https://api.example.test/brand/mail/logo.png')
        ->toContain('support@agent1o1.com')
        ->toContain('You get this because you run the platform.')
        ->toContain('Test alert')
        ->and(file_exists(public_path('brand/mail/logo.png')))->toBeTrue();
});
