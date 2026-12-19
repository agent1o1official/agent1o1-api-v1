<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks\Billing;

use App\Actions\Billing\IngestBillingWebhook;
use App\Data\Billing\WebhookDelivery;
use App\Enums\Billing\PaymentGateway;
use App\Http\Controllers\Controller;
use App\Services\Billing\Payments\PaymentManager;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Take Stripe's and Razorpay's billing webhooks.
 *
 * Without a signing secret anyone could forge a paid checkout, so the endpoint refuses to work at all outside tests.
 */
final class PaymentWebhookController extends Controller
{
    /** Check the signature and handle the event once. */
    public function __invoke(Request $request, string $gateway, PaymentManager $payments, IngestBillingWebhook $ingestBillingWebhook): Response
    {
        $handler = $payments->webhooks(PaymentGateway::from($gateway));
        $rawBody = $request->getContent();

        if (! $handler->isConfigured()) {
            abort_unless(app()->environment('testing'), 503, 'The webhook signing secret is not configured.');
        } elseif (! $handler->hasValidSignature($rawBody, (string) $request->header($handler->signatureHeader()))) {
            abort(403, 'Invalid webhook signature.');
        }

        $headers = [];

        foreach ($request->headers->keys() as $name) {
            $headers[$name] = (string) $request->headers->get($name);
        }

        $delivery = $handler->delivery($rawBody, $headers);

        if (! $delivery instanceof WebhookDelivery) {
            return response('Webhook ignored: no event id.');
        }

        return response($ingestBillingWebhook->handle($delivery) ? 'Webhook handled.' : 'Webhook already processed.');
    }
}
