<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

it('keeps api answers from loading anything or being framed', function (): void {
    $this->getJson('/api/v1/missing')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'")
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeaderMissing('Strict-Transport-Security');
});

it('lets a page the api serves style itself and post back, and keeps a policy a controller set', function (): void {
    Route::get('/api/test-page', fn (): string => '<form method="post"></form>');
    Route::get('/api/test-file', fn () => response('x')->header('Content-Security-Policy', 'sandbox'));

    expect($this->get('/api/test-page')->headers->get('Content-Security-Policy'))->toContain("style-src 'unsafe-inline'")->toContain("form-action 'self'")
        ->and($this->get('/api/test-file')->headers->get('Content-Security-Policy'))->toBe('sandbox');
});

it('takes requests as https in production behind the proxy, and tells browsers to keep to it', function (): void {
    config()->set('app.url', 'https://api.example.test');
    app()->detectEnvironment(fn (): string => 'production');
    Route::get('/api/test-scheme', fn (): string => request()->getScheme());

    $this->get('http://api.example.test/api/test-scheme')
        ->assertSee('https')
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
});
