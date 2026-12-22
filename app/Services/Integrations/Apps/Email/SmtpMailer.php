<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Email;

use App\Services\Http\SafeHttp;
use App\Services\Integrations\Nodes\Cast;
use InvalidArgumentException;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Symfony\Component\Mime\Email;
use Throwable;

/**
 * Talks to the mail server a member connected, from the settings stored on the
 * account (host, port, encryption, login). The one place a connection to it is
 * made, so the Email nodes and the connection check can't disagree about how.
 */
class SmtpMailer
{
    /**
     * An SMTP connection to the account's server (not opened until used).
     *
     * The server must have a public address, and the connection is pinned to it,
     * so these settings can't be used to reach our own network.
     *
     * @param  array<string, mixed>  $account
     *
     * @throws InvalidArgumentException when the settings are incomplete or the server is not public
     */
    public function transport(array $account): EsmtpTransport
    {
        $host = trim(Cast::string($account['host'] ?? ''));
        $port = Cast::int($account['port'] ?? 0);

        if ($host === '' || $port < 1 || $port > 65535) {
            throw new InvalidArgumentException('The SMTP account needs a host and a port. Edit the connection in Apps.');
        }

        $addresses = resolve(SafeHttp::class)->publicAddresses($host);
        // Only one address is pinned, so prefer IPv4, which every server network can reach.
        $address = array_find($addresses, fn (string $ip): bool => ! str_contains($ip, ':')) ?? $addresses[0];

        $encryption = strtolower(trim(Cast::string($account['encryption'] ?? '')));

        // "ssl" is a connection that is encrypted from the first byte (port 465). "tls" asks
        // the server to upgrade (STARTTLS, port 587). With nothing chosen the port decides.
        $transport = new EsmtpTransport($host, $port, match ($encryption) {
            'ssl' => true,
            'tls', 'none' => false,
            default => null,
        });

        $stream = $transport->getStream();

        if ($stream instanceof SocketStream) {
            // The certificate is still checked against the name typed in, not the pinned address.
            $stream->setHost(str_contains($address, ':') ? "[{$address}]" : $address);
            $stream->setStreamOptions(['ssl' => ['peer_name' => $host]]);
        }

        if ($encryption === 'none') {
            $transport->setAutoTls(false);
        }

        $username = Cast::string($account['username'] ?? '');

        if ($username !== '') {
            $transport->setUsername($username);
            $transport->setPassword(Cast::string($account['api_key'] ?? ''));
        }

        return $transport;
    }

    /**
     * Open a connection to the server and log in, without sending anything.
     *
     * @param  array<string, mixed>  $account
     *
     * @throws InvalidArgumentException when the settings are incomplete
     * @throws Throwable when the server can't be reached or refuses the login
     */
    public function verify(array $account): void
    {
        $transport = $this->transport($account);

        try {
            $transport->start();
        } finally {
            try {
                $transport->stop();
            } catch (Throwable) {
                // Closing a connection that is already gone is not a failure.
            }
        }
    }

    /**
     * Send one message through the account's server.
     *
     * @param  array<string, mixed>  $account
     */
    public function send(array $account, Email $message): void
    {
        new Mailer($this->transport($account))->send($message);
    }

    /**
     * The "From" of the account, used when a message doesn't name its own.
     *
     * @param  array<string, mixed>  $account
     *
     * @return array{address: string, name: string}
     *
     * @throws InvalidArgumentException when the account has no address
     */
    public function sender(array $account): array
    {
        $address = trim(Cast::string($account['from_address'] ?? ''));

        if ($address === '' || filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('The SMTP account needs a valid From address. Edit the connection in Apps.');
        }

        return ['address' => $address, 'name' => trim(Cast::string($account['from_name'] ?? ''))];
    }
}
