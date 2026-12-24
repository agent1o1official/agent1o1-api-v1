<?php

declare(strict_types=1);

namespace App\Services\Billing\Payments\Razorpay;

use App\Enums\Billing\PaymentGateway;
use App\Exceptions\Billing\PaymentGatewayFailed;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Call Razorpay's REST API with the account keys. */
final class RazorpayClient
{
    /**
     * Send a POST request.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     *
     * @return array<string, mixed>
     *
     * @throws PaymentGatewayFailed
     */
    public function post(string $path, array $payload = [], array $headers = []): array
    {
        return $this->send(fn (PendingRequest $request): Response => $request->withHeaders($headers)->post($path, $payload));
    }

    /**
     * Send a GET request.
     *
     * @return array<string, mixed>
     *
     * @throws PaymentGatewayFailed
     */
    public function get(string $path): array
    {
        return $this->send(fn (PendingRequest $request): Response => $request->get($path));
    }

    /**
     * Send a PATCH request.
     *
     * @param  array<string, mixed>  $payload
     *
     * @return array<string, mixed>
     *
     * @throws PaymentGatewayFailed
     */
    public function patch(string $path, array $payload = []): array
    {
        return $this->send(fn (PendingRequest $request): Response => $request->patch($path, $payload));
    }

    /**
     * Send a GET request with a query.
     *
     * @param  array<string, mixed>  $query
     *
     * @return array<string, mixed>
     *
     * @throws PaymentGatewayFailed
     */
    public function list(string $path, array $query): array
    {
        return $this->send(fn (PendingRequest $request): Response => $request->get($path, $query));
    }

    /**
     * Send a request and get its decoded JSON, with Razorpay's own error message on failure.
     *
     * @param  Closure(PendingRequest): Response  $call
     *
     * @return array<string, mixed>
     *
     * @throws PaymentGatewayFailed
     */
    private function send(Closure $call): array
    {
        try {
            $response = $call(Http::baseUrl(rtrim(config()->string('payments.gateways.razorpay.base_url'), '/'))
                ->withBasicAuth(config()->string('payments.gateways.razorpay.key_id', ''), config()->string('payments.gateways.razorpay.key_secret', ''))
                ->acceptJson()
                ->asJson()
                ->timeout(config()->integer('payments.gateways.razorpay.timeout', 20)));
        } catch (ConnectionException $exception) {
            throw new PaymentGatewayFailed(PaymentGateway::Razorpay, 'Razorpay could not be reached.', $exception);
        }

        if ($response->failed()) {
            $message = $response->json('error.description');

            throw new PaymentGatewayFailed(PaymentGateway::Razorpay, is_string($message) ? $message : "Razorpay answered HTTP {$response->status()}.", $response->toException());
        }

        $data = $response->json();

        return is_array($data) ? array_combine(array_map(strval(...), array_keys($data)), $data) : [];
    }
}
