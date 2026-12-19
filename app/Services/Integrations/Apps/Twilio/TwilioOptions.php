<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Twilio;

use App\Exceptions\Integrations\ConnectorFailed;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Options\HttpOptionsSource;
use App\Services\Integrations\Options\NodeOption;
use App\Services\Integrations\Options\NodeOptionsPage;
use App\Services\Integrations\Options\NodeOptionsQuery;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * The account's phone numbers, Messaging Services and Verify services. The
 * connection is an account SID and an auth token, sent as basic auth. Twilio
 * can't search a list, so a search filters what was fetched.
 */
class TwilioOptions extends HttpOptionsSource
{
    private const int PAGE_SIZE = 200;

    public function sources(): array
    {
        return ['twilio.numbers', 'twilio.messaging_services', 'twilio.verify_services'];
    }

    protected function appName(): string
    {
        return 'Twilio';
    }

    /**
     * Basic auth with the account SID (kept on the connection) and its token.
     *
     * @throws ConnectorFailed
     */
    protected function http(NodeOptionsQuery $query): PendingRequest
    {
        $sid = trim(Cast::string($query->credentialData['account_sid'] ?? ''));

        if ($sid === '') {
            throw new ConnectorFailed('Add the Account SID to the Twilio connection to load this list.');
        }

        return Http::withBasicAuth($sid, Cast::string($query->token))->acceptJson()->timeout(self::TIMEOUT_SECONDS);
    }

    public function load(string $source, NodeOptionsQuery $query): NodeOptionsPage
    {
        return match ($source) {
            'twilio.messaging_services' => $this->services($query, 'https://messaging.twilio.com/v1/Services'),
            'twilio.verify_services' => $this->services($query, 'https://verify.twilio.com/v2/Services'),
            default => $this->numbers($query),
        };
    }

    private function numbers(NodeOptionsQuery $query): NodeOptionsPage
    {
        $sid = trim(Cast::string($query->credentialData['account_sid'] ?? ''));
        $body = $this->getJson($query, "https://api.twilio.com/2010-04-01/Accounts/{$sid}/IncomingPhoneNumbers.json", ['PageSize' => self::PAGE_SIZE]);

        return new NodeOptionsPage(
            collect(Cast::rows($body['incoming_phone_numbers'] ?? []))
                ->filter(fn (array $number): bool => isset($number['phone_number']) && $query->matches(Cast::string($number['phone_number']), Cast::string($number['friendly_name'] ?? '')))
                ->map(fn (array $number): NodeOption => new NodeOption(Cast::string($number['phone_number']), Cast::string($number['phone_number']), ($number['friendly_name'] ?? '') !== $number['phone_number'] ? ($number['friendly_name'] ?? null) : null)),
        );
    }

    private function services(NodeOptionsQuery $query, string $url): NodeOptionsPage
    {
        $body = $this->getJson($query, $url, ['PageSize' => 100]);

        return new NodeOptionsPage(
            collect(Cast::rows($body['services'] ?? []))
                ->filter(fn (array $service): bool => isset($service['sid']) && $query->matches(Cast::string($service['friendly_name'] ?? ''), Cast::string($service['sid'])))
                ->map(fn (array $service): NodeOption => new NodeOption(Cast::string($service['sid']), $service['friendly_name'] ?? null, $service['sid'])),
        );
    }
}
