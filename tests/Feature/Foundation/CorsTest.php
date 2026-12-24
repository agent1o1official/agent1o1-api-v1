<?php

declare(strict_types=1);

it('lets only the frontend call the api from a browser', function (string $origin, bool $allowed): void {
    config()->set('cors.allowed_origins', ['https://beta.example.test', 'https://app.example.test']);

    $response = $this->call('OPTIONS', '/api/v1/missing', server: [
        'HTTP_ORIGIN' => $origin,
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
    ]);

    expect($response->headers->get('Access-Control-Allow-Origin') === $origin)->toBe($allowed);
})->with([
    'the frontend' => ['https://beta.example.test', true],
    'another website' => ['https://evil.example.test', false],
]);

it('lets the frontend read how long to wait', function (): void {
    config()->set('cors.allowed_origins', ['https://app.example.test']);

    $this->getJson('/api/v1/missing', ['Origin' => 'https://app.example.test'])
        ->assertHeader('Access-Control-Expose-Headers', 'Retry-After');
});
