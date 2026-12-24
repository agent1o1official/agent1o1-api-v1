<?php

declare(strict_types=1);

use App\Services\Channels\SenderProof;

it('proves a sender only by what the receiving server added on top, for the sender\'s own domain', function (string $from, array $headers, bool $proven, ?string $server = null): void {
    config()->set('channels.email.authserv_id', $server);

    expect(resolve(SenderProof::class)->isProven($from, array_map(fn (array $header): array => ['name' => $header[0], 'value' => $header[1]], $headers)))->toBe($proven);
})->with([
    'spf pass' => ['sam@example.com', [['Received-SPF', 'Pass (ok) identity=mailfrom; envelope-from=bounce@mail.example.com;']], true],
    'no headers' => ['sam@example.com', [], false],
    'spf fail' => ['sam@example.com', [['Received-SPF', 'Fail (no) envelope-from=sam@example.com;']], false],
    'spf pass for another domain' => ['sam@example.com', [['Received-SPF', 'Pass (ok) envelope-from=me@evil.test;']], false],
    'a lookalike domain' => ['sam@example.com', [['Received-SPF', 'Pass (ok) envelope-from=me@notexample.com;']], false],
    'a pass the sender wrote below the real one' => ['sam@example.com', [['Received-SPF', 'Fail envelope-from=sam@example.com;'], ['Received-SPF', 'Pass envelope-from=sam@example.com;']], false],
    'results of an unnamed server' => ['sam@example.com', [['Authentication-Results', 'mx.evil.test; dmarc=pass']], false],
    'results of another server' => ['sam@example.com', [['Authentication-Results', 'mx.evil.test; dmarc=pass']], false, 'mx.ours.test'],
    'dkim pass at our server' => ['sam@example.com', [['Authentication-Results', 'mx.ours.test; dkim=pass header.d=example.com; spf=fail']], true, 'mx.ours.test'],
    'dkim pass for another domain' => ['sam@example.com', [['Authentication-Results', 'mx.ours.test; dkim=pass header.d=evil.test']], false, 'mx.ours.test'],
    'no address' => ['sam', [['Received-SPF', 'Pass envelope-from=sam@example.com;']], false],
]);
