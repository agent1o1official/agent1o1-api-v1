<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks\Triggers;

use App\Data\Triggers\IncomingEvent;
use App\Enums\Triggers\TriggerType;
use App\Enums\Triggers\WebhookAuthentication;
use App\Http\Controllers\Controller;
use App\Models\Runs\Run;
use App\Models\Triggers\Trigger;
use App\Models\Triggers\TriggerEvent;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Triggers\TriggerIntake;
use App\Services\Triggers\WebhookSignatureVerifier;
use Illuminate\Http\Request;
use Illuminate\Support\Sleep;
use Symfony\Component\HttpFoundation\Response;

/**
 * Take a webhook at a trigger's private URL; the token in the URL is the whole of the auth.
 *
 * Ignored, duplicate and skipped events still answer 200, since providers
 * retry and then disable a hook that answers otherwise.
 */
final class TriggerWebhookController extends Controller
{
    /** Take the request: a provider's GET check, or an event. */
    public function __invoke(string $token, Request $request, WebhookSignatureVerifier $verifier, TriggerIntake $intake): Response
    {
        $trigger = Trigger::query()->where('token', $token)->where('type', TriggerType::Webhook)->where('is_active', true)->first();

        abort_if($trigger === null, 404);

        if ($request->isMethod('GET')) {
            return $this->answerGetChallenge($trigger, $request);
        }

        $rawBody = $request->getContent();

        if (strlen($rawBody) > config()->integer('triggers.max_webhook_body_kb') * 1024) {
            return response('Payload too large.', 413);
        }

        $headers = [];

        foreach ($request->headers->all() as $name => $values) {
            $headers[(string) $name] = Cast::string($values[0] ?? '');
        }
        $incoming = new IncomingEvent(TriggerType::Webhook, $this->payloadFor($trigger, $request, $rawBody), $this->deliveryId($trigger, $request), mb_substr(mb_scrub($rawBody), 0, config()->integer('triggers.payload_snippet_chars')), $headers);

        if (! $verifier->verify($trigger, $request, $rawBody)) {
            $usesToken = $verifier->usesHeaderToken($trigger);
            $intake->reject($trigger, $incoming, $usesToken ? 'Token verification failed.' : 'Signature verification failed.');

            return response($usesToken ? 'Invalid token.' : 'Invalid signature.', 401);
        }

        if ($request->input('type') === 'url_verification' && is_string($request->input('challenge'))) {
            return response()->json(['challenge' => $request->input('challenge')]);
        }

        $event = $intake->receive($trigger, $incoming);

        if (($trigger->config['response_mode'] ?? 'immediate') === 'wait') {
            return $this->respondWithResult($trigger, $event);
        }

        return response()->json(['status' => 'accepted', 'event_id' => $event->id, 'run_id' => $event->run_id, 'duplicate' => ! $event->wasRecentlyCreated]);
    }

    /** Answer Meta's subscribe check against the trigger's secret; any other GET is a 404. */
    private function answerGetChallenge(Trigger $trigger, Request $request): Response
    {
        $secret = $trigger->signing_secret ?? '';
        $challenge = $request->query('hub_challenge', $request->query('hub.challenge'));
        $token = Cast::string($request->query('hub_verify_token', $request->query('hub.verify_token', '')));
        $mode = $request->query('hub_mode', $request->query('hub.mode'));

        abort_unless($mode === 'subscribe' && is_string($challenge) && $secret !== '', 404);
        abort_unless(hash_equals($secret, $token), 403);

        return response($challenge, 200, ['Content-Type' => 'text/plain']);
    }

    /**
     * Get what the run receives: the fields sent, anything else whole under body, and the headers the trigger passes on.
     *
     * @return array<string, mixed>
     */
    private function payloadFor(Trigger $trigger, Request $request, string $rawBody): array
    {
        /** @var array<string, mixed> $payload */
        $payload = $request->all();

        if ($rawBody !== '' && ($payload === [] || ! $request->isJson() && ! str_contains(Cast::string($request->header('Content-Type')), 'form'))) {
            $payload['body'] = mb_scrub($rawBody);
        }

        $passed = [];

        foreach (Cast::strings($trigger->config['pass_headers'] ?? []) as $name) {
            $name = strtolower(trim($name));
            $value = $request->header($name);

            if ($name !== '' && ! in_array($name, $this->credentialHeaders($trigger), true) && is_string($value)) {
                $passed[$name] = $value;
            }
        }

        if ($passed !== []) {
            $payload['_headers'] = $passed;
        }

        return $payload;
    }

    /**
     * Get the headers that carry the sender's credentials and so never reach a run.
     *
     * @return list<string>
     */
    private function credentialHeaders(Trigger $trigger): array
    {
        $header = $trigger->config['header_name'] ?? null;

        return ['authorization', 'cookie', 'proxy-authorization', 'x-signature-256', 'x-hub-signature-256', 'stripe-signature', 'x-slack-signature', strtolower(is_string($header) ? $header : WebhookAuthentication::DEFAULT_HEADER)];
    }

    /** Get the id the same delivery always has: the preset's header or field, else an idempotency key the sender chose. */
    private function deliveryId(Trigger $trigger, Request $request): ?string
    {
        $preset = $trigger->preset();

        if ($preset?->dedupeHeader !== null && is_string($value = $request->header($preset->dedupeHeader))) {
            return $value;
        }

        if ($preset?->dedupePayloadPath !== null && is_scalar($value = data_get($request->all(), $preset->dedupePayloadPath))) {
            return (string) $value;
        }

        $key = $request->header('Idempotency-Key') ?? $request->header('X-Request-Id');

        return is_string($key) && $key !== '' ? 'key:'.(strlen($key) <= 200 ? $key : hash('sha256', $key)) : null;
    }

    /** Wait, up to the trigger's timeout, for the run to finish and answer with its output; a run still going answers 202. */
    private function respondWithResult(Trigger $trigger, TriggerEvent $event): Response
    {
        $timeout = max(1, min(Cast::int($trigger->config['response_timeout_seconds'] ?? 10), config()->integer('triggers.max_sync_wait_seconds')));
        $deadline = microtime(true) + $timeout;

        do {
            $event->refresh();
            $run = $event->run_id === null ? null : Run::query()->find($event->run_id);
            $settled = $run === null ? $event->status->isTerminal() : $run->status->isTerminal();

            if ($settled || microtime(true) >= $deadline) {
                break;
            }

            Sleep::usleep(200_000);
        } while (true);

        $body = ['event_id' => $event->id, 'run_id' => $run?->id];

        if (! $run instanceof Run) {
            $waiting = ! $event->status->isTerminal();

            return response()->json(['status' => $waiting ? 'queued' : $event->status->value, ...$body, 'reason' => $event->error], $waiting ? 202 : 200);
        }

        if (! $run->status->isTerminal()) {
            return response()->json(['status' => 'running', ...$body], 202);
        }

        return response()->json(['status' => $run->status->value, ...$body, 'output' => $run->output, 'error' => $run->error], $run->status->value === 'completed' ? 200 : 500);
    }
}
