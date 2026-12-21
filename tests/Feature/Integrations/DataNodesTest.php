<?php

declare(strict_types=1);

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Models\Integrations\WorkspaceDataEntry;
use App\Models\Workspaces\Workspace;
use App\Services\Artifacts\DocumentRenderer;
use App\Services\Http\SafeHttp;
use App\Services\Integrations\Nodes\DataTransform\DataStoreNode;
use App\Services\Integrations\Registry\NodeRegistry;
use App\Services\Integrations\Web\HtmlDocument;
use App\Services\Integrations\Web\SelectorToXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpWord\IOFactory as WordIOFactory;
use PhpOffice\PhpWord\PhpWord;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->workspace = Workspace::factory()->create();
    $this->context = new NodeContext($this->workspace->id, input: ['nodes' => ['fetch' => ['output' => ['email' => 'ana@example.com', 'name' => 'ana']]]]);
});

it('maps fields from earlier steps', function (): void {
    $output = resolve(NodeRegistry::class)->resolve('transform')->execute($this->context, ['mapping' => ['email' => 'nodes.fetch.output.email']]);

    expect($output)->toBe(['email' => 'ana@example.com']);
});

it('runs whitelisted operations on earlier output', function (): void {
    $output = resolve(NodeRegistry::class)->resolve('run_code')->execute($this->context, ['operations' => [
        ['op' => 'uppercase', 'path' => 'nodes.fetch.output.name', 'output' => 'shout'],
        ['op' => 'concat', 'paths' => ['nodes.fetch.output.name', 'nodes.fetch.output.email'], 'output' => 'joined'],
    ]]);

    expect($output)->toBe(['shout' => 'ANA', 'joined' => 'anaana@example.com']);
});

it('keeps values per workspace and lists them by prefix, wildcards included', function (): void {
    $node = resolve(NodeRegistry::class)->resolve('data_store');

    $node->execute($this->context, ['operation' => 'set', 'key' => 'order_1', 'value' => '41']);
    $node->execute($this->context, ['operation' => 'set', 'key' => 'orderX2', 'value' => '42']);
    $node->execute(new NodeContext(Workspace::factory()->create()->id), ['operation' => 'set', 'key' => 'order_3', 'value' => '43']);

    expect($node->execute($this->context, ['operation' => 'get', 'key' => 'order_1'])['value'])->toBe('41')
        ->and($node->execute($this->context, ['operation' => 'list_keys', 'prefix' => 'order_'])['keys'])->toBe(['order_1']);
});

it('calls an api but never follows a redirect to a private address', function (): void {
    $this->app->instance(SafeHttp::class, new SafeHttp(fn (string $host): array => $host === 'api.example.com' ? ['93.184.216.34'] : ['10.0.0.5']));
    Http::fake([
        'api.example.com/start' => Http::response('', 302, ['Location' => 'https://internal.example.com/secret']),
    ]);

    expect(fn () => resolve(NodeRegistry::class)->resolve('call_api')->execute($this->context, ['method' => 'GET', 'url' => 'https://api.example.com/start']))
        ->toThrow(InvalidArgumentException::class, 'private or reserved address');

    Http::assertSentCount(1);
});

it('refuses ipv6 addresses that carry a private ipv4 address', function (string $ip): void {
    expect(new SafeHttp(fn (string $host): array => [$ip])->problemWith('https://sneaky.example.com/'))->toContain('private or reserved address')
        ->and((new SafeHttp)->problemWith("http://[{$ip}]/"))->toContain('private or reserved address');
})->with(['::ffff:127.0.0.1', '::ffff:a9fe:a9fe', '64:ff9b::a00:5', '2002:c0a8:0101::1']);

it('allows ipv6 addresses that carry a public ipv4 address', function (): void {
    expect(new SafeHttp(fn (string $host): array => ['::ffff:93.184.216.34'])->problemWith('https://example.com/'))->toBeNull();
});

it('drops credentials when a redirect leaves the site', function (): void {
    $this->app->instance(SafeHttp::class, new SafeHttp(fn (string $host): array => ['93.184.216.34']));
    Http::fake([
        'api.example.com/start' => Http::response('', 302, ['Location' => 'https://other.example.org/landing']),
        'other.example.org/landing' => Http::response(['ok' => true]),
    ]);

    resolve(NodeRegistry::class)->resolve('call_api')->execute($this->context, ['method' => 'GET', 'url' => 'https://api.example.com/start', 'headers' => ['Authorization' => 'Bearer secret']]);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'other.example.org') && ! $request->hasHeader('Authorization'));
});

it('keeps every csv column when generated headings collide with explicit ones', function (): void {
    $node = resolve(NodeRegistry::class)->resolve('csv_parse');

    $output = $node->execute($this->context, ['text' => "name,name,name_2,,column_5,0\na,b,c,d,e,f"]);

    expect($output['headers'])->toBe(['name', 'name_3', 'name_2', 'column_4', 'column_5', '0'])
        ->and(array_values($output['rows'][0]))->toBe(['a', 'b', 'c', 'd', 'e', 'f']);
});

it('keeps rows that follow a long run of blank csv lines', function (): void {
    $node = resolve(NodeRegistry::class)->resolve('csv_parse');

    $output = $node->execute($this->context, ['text' => "a,b\n1,2\n".str_repeat("\n", 20001).'3,4']);

    expect($output['row_count'])->toBe(2)
        ->and($output['rows'][1])->toBe(['a' => '3', 'b' => '4']);
});

it('rejects a csv with more rows than the limit', function (): void {
    $node = resolve(NodeRegistry::class)->resolve('csv_parse');

    $node->execute($this->context, ['text' => "a\n".implode("\n", array_fill(0, 20001, 'x'))]);
})->throws(InvalidArgumentException::class, 'more than 20,000 rows');

it('detects the separator outside quoted text', function (): void {
    $node = resolve(NodeRegistry::class)->resolve('csv_parse');

    $output = $node->execute($this->context, ['text' => "name;comment\nAnn;\"apples,pears,plums,oranges\""]);

    expect($output['headers'])->toBe(['name', 'comment'])
        ->and($output['rows'][0]['comment'])->toBe('apples,pears,plums,oranges');
});

it('accepts 200 csv columns and rejects 201 before returning rows', function (): void {
    $node = resolve(NodeRegistry::class)->resolve('csv_parse');
    $row = fn (int $columns): string => implode(',', range(1, $columns));

    expect($node->execute($this->context, ['text' => $row(200)."\n".$row(200)])['headers'])->toHaveCount(200);

    $node->execute($this->context, ['text' => $row(200)."\n".$row(201)]);
})->throws(InvalidArgumentException::class, 'more than 200 columns');

it('shows an iso date with its own offset in the selected timezone', function (): void {
    $node = resolve(NodeRegistry::class)->resolve('date_time');
    $config = ['operation' => 'format', 'timezone' => 'Asia/Kolkata', 'format' => 'H:i'];

    $iso = $node->execute($this->context, [...$config, 'value' => '2026-03-01T14:30:00Z']);
    $numeric = $node->execute($this->context, [...$config, 'value' => 1772375400]);

    expect($iso['result'])->toBe('20:00')
        ->and($iso)->toBe($numeric);
});

it('starts a counter or list from a locked row, adding to it and restarting once it expires', function (): void {
    $node = resolve(NodeRegistry::class)->resolve('data_store');

    $node->execute($this->context, ['operation' => 'increment', 'key' => 'hits', 'amount' => 2, 'expires_in_days' => 1]);
    expect($node->execute($this->context, ['operation' => 'increment', 'key' => 'hits', 'amount' => 3])['value'])->toBe(5);

    $node->execute($this->context, ['operation' => 'append', 'key' => 'seen', 'value' => 'a']);
    expect($node->execute($this->context, ['operation' => 'append', 'key' => 'seen', 'value' => 'b'])['value'])->toBe(['a', 'b']);

    $this->travel(2)->days();
    expect($node->execute($this->context, ['operation' => 'increment', 'key' => 'hits', 'amount' => 1])['value'])->toBe(1);
});

it('rejects a run code operation outside the whitelist', function (): void {
    expect(fn (): array => runNode('run_code', ['operations' => [['op' => 'eval', 'output' => 'x']]], $this->workspace))->toThrow(InvalidArgumentException::class);
});

it('calls an api that resolves to a public address', function (): void {
    $this->app->instance(SafeHttp::class, new SafeHttp(fn (string $host): array => ['93.184.216.34']));
    Http::fake(['api.example.com/*' => Http::response(['ok' => true])]);

    $output = runNode('call_api', ['method' => 'GET', 'url' => 'https://api.example.com/status'], $this->workspace);

    expect($output['status'])->toBe(200)
        ->and($output['body'])->toBe(['ok' => true]);
});

it('refuses an api call to a loopback, metadata or private address, or another scheme', function (string $url): void {
    expect(fn (): array => runNode('call_api', ['method' => 'GET', 'url' => $url], $this->workspace))->toThrow(InvalidArgumentException::class);

    Http::assertNothingSent();
})->with(['http://127.0.0.1/admin', 'http://169.254.169.254/latest/meta-data/', 'http://10.0.0.5/internal', 'file:///etc/passwd']);

it('parses csv text into rows keyed by the headings', function (): void {
    expect(runNode('csv_parse', ['text' => "name,email\nAda,ada@x.com\n\"Lovelace, A\",a@x.com\n,\n"], $this->workspace))->toMatchArray([
        'headers' => ['name', 'email'],
        'row_count' => 2,
        'rows' => [['name' => 'Ada', 'email' => 'ada@x.com'], ['name' => 'Lovelace, A', 'email' => 'a@x.com']],
    ]);
});

it('detects a semicolon or tab separator, copes with a byte order mark and names blank and repeated headings', function (): void {
    $semicolon = runNode('csv_parse', ['text' => "\xEF\xBB\xBFa;b;;a\n1;2;3;4"], $this->workspace);
    $tab = runNode('csv_parse', ['text' => "x\ty\n1\t2"], $this->workspace);

    expect($semicolon['headers'])->toBe(['a', 'b', 'column_3', 'a_2'])
        ->and($semicolon['rows'][0])->toBe(['a' => '1', 'b' => '2', 'column_3' => '3', 'a_2' => '4'])
        ->and($tab['rows'])->toBe([['x' => '1', 'y' => '2']]);
});

it('numbers the columns when there is no heading row and pads short rows', function (): void {
    expect(runNode('csv_parse', ['text' => "1,2,3\n4,5", 'has_header' => false], $this->workspace)['rows'])
        ->toBe([['column_1' => '1', 'column_2' => '2', 'column_3' => '3'], ['column_1' => '4', 'column_2' => '5', 'column_3' => '']]);
});

it('reads an excel file, the named sheet and the first by default', function (): void {
    $book = resolve(DocumentRenderer::class)->xlsx(json_encode(['sheets' => [
        ['name' => 'People', 'rows' => [['name', 'age'], ['Ada', 36]]],
        ['name' => 'Other', 'rows' => [['x'], ['1']]],
    ]], JSON_THROW_ON_ERROR));
    $base64 = base64_encode($book);
    $mime = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    expect(runNode('csv_parse', ['file_base64' => $base64, 'mime_type' => $mime], $this->workspace)['rows'])->toBe([['name' => 'Ada', 'age' => 36]])
        ->and(runNode('csv_parse', ['file_base64' => $base64, 'mime_type' => $mime, 'sheet' => 'Other'], $this->workspace)['rows'])->toBe([['x' => 1]])
        ->and(fn (): array => runNode('csv_parse', ['file_base64' => $base64, 'mime_type' => $mime, 'sheet' => 'Nope'], $this->workspace))->toThrow(InvalidArgumentException::class);
});

it('needs a source for the csv', function (): void {
    expect(fn (): array => runNode('csv_parse', [], $this->workspace))->toThrow(InvalidArgumentException::class, 'Give the file');
});

it('formats rows as a csv file with quoting, and protects against spreadsheet formulas', function (): void {
    $output = runNode('table_format', [
        'rows' => [['name' => 'Ada, L', 'note' => '=HYPERLINK("x")', 'n' => -5], ['name' => 'Bob', 'note' => 'ok', 'n' => 3]],
        'format' => 'csv',
        'filename' => 'people.csv',
    ], $this->workspace);

    expect($output['text'])->toBe("name,note,n\n\"Ada, L\",\"'=HYPERLINK(\"\"x\"\")\",-5\nBob,ok,3\n")
        ->and($output['file'])->toMatchArray(['filename' => 'people.csv', 'mime_type' => 'text/csv'])
        ->and(base64_decode((string) $output['file']['content_base64'], true))->toBe($output['text'])
        ->and($output['row_count'])->toBe(2);
});

it('can leave formulas alone, choose columns and write a markdown or an escaped html table', function (): void {
    expect(runNode('table_format', ['rows' => [['a' => 'x|y', 'b' => 2, 'c' => 'z']], 'format' => 'markdown', 'columns' => ['b', 'a']], $this->workspace)['text'])->toBe("| b | a |\n| --- | --- |\n| 2 | x\\|y |")
        ->and(runNode('table_format', ['rows' => [['v' => '=1+1']], 'format' => 'csv', 'protect_formulas' => false], $this->workspace)['text'])->toBe("v\n=1+1\n")
        ->and(runNode('table_format', ['rows' => [['name' => '<script>alert(1)</script>']], 'format' => 'html'], $this->workspace)['text'])
        ->toBe('<table><thead><tr><th>name</th></tr></thead><tbody><tr><td>&lt;script&gt;alert(1)&lt;/script&gt;</td></tr></tbody></table>');
});

it('refuses table rows that are not a list', function (): void {
    expect(fn (): array => runNode('table_format', ['rows' => ['a' => 1], 'format' => 'csv'], $this->workspace))->toThrow(InvalidArgumentException::class, 'list of objects')
        ->and(fn (): array => runNode('table_format', ['rows' => 'nope', 'format' => 'csv'], $this->workspace))->toThrow(InvalidArgumentException::class);
});

dataset('people', [[[
    ['name' => 'Ada', 'team' => 'eng', 'pay' => 10],
    ['name' => 'Bob', 'team' => 'eng', 'pay' => 20],
    ['name' => 'Cy', 'team' => 'ops', 'pay' => 30],
    ['name' => 'Ada', 'team' => 'eng', 'pay' => 10],
]]]);

it('removes duplicate rows, by whole row or by chosen columns', function (array $people): void {
    $whole = runNode('table', ['operation' => 'dedupe', 'rows' => $people], $this->workspace);

    expect($whole['row_count'])->toBe(3)
        ->and($whole['removed'])->toBe(1)
        ->and(array_column(runNode('table', ['operation' => 'dedupe', 'rows' => $people, 'columns' => ['team']], $this->workspace)['rows'], 'name'))->toBe(['Ada', 'Cy']);
})->with('people');

it('groups rows and totals them, refusing a malformed total or a group with no column', function (array $people): void {
    expect(runNode('table', ['operation' => 'group', 'rows' => $people, 'columns' => ['team'], 'aggregates' => ['people' => 'count', 'total' => 'sum:pay', 'average' => 'avg:pay', 'top' => 'max:pay', 'low' => 'min:pay']], $this->workspace)['rows'])->toBe([
        ['team' => 'eng', 'people' => 3, 'total' => 40, 'average' => 13.3333, 'top' => 20, 'low' => 10],
        ['team' => 'ops', 'people' => 1, 'total' => 30, 'average' => 30.0, 'top' => 30, 'low' => 30],
    ])
        ->and(fn (): array => runNode('table', ['operation' => 'group', 'rows' => $people, 'columns' => ['team'], 'aggregates' => ['x' => 'sum']], $this->workspace))->toThrow(InvalidArgumentException::class)
        ->and(fn (): array => runNode('table', ['operation' => 'group', 'rows' => $people, 'columns' => []], $this->workspace))->toThrow(InvalidArgumentException::class);
})->with('people');

it('sorts by several columns, numerically where it can', function (): void {
    $rows = runNode('table', ['operation' => 'sort', 'rows' => [['n' => 10, 'x' => 'b'], ['n' => 9, 'x' => 'a'], ['n' => 10, 'x' => 'a']], 'columns' => ['n', 'x'], 'direction' => 'desc'], $this->workspace)['rows'];

    expect(array_map(fn (array $row): string => $row['n'].$row['x'], $rows))->toBe(['10b', '10a', '9a']);
});

it('keeps rows that match a condition, keeps or renames columns and limits the count', function (array $people): void {
    expect(array_column(runNode('table', ['operation' => 'filter', 'rows' => $people, 'column' => 'pay', 'condition' => 'greater_than', 'value' => '15'], $this->workspace)['rows'], 'name'))->toBe(['Bob', 'Cy'])
        ->and(runNode('table', ['operation' => 'select', 'rows' => $people, 'columns' => ['name']], $this->workspace)['rows'][0])->toBe(['name' => 'Ada'])
        ->and(runNode('table', ['operation' => 'rename', 'rows' => [['name' => 'Ada']], 'mapping' => ['name' => 'full_name']], $this->workspace)['rows'])->toBe([['full_name' => 'Ada']])
        ->and(runNode('table', ['operation' => 'limit', 'rows' => $people, 'count' => 2], $this->workspace)['removed'])->toBe(2);
})->with('people');

it('refuses rows that are not a list, an unknown condition and a missing column', function (array $people): void {
    expect(fn (): array => runNode('table', ['operation' => 'dedupe', 'rows' => 'nope'], $this->workspace))->toThrow(InvalidArgumentException::class, 'list of objects')
        ->and(fn (): array => runNode('table', ['operation' => 'filter', 'rows' => $people, 'column' => 'pay', 'condition' => 'sort_of'], $this->workspace))->toThrow(InvalidArgumentException::class, 'Unsupported condition')
        ->and(fn (): array => runNode('table', ['operation' => 'filter', 'rows' => $people, 'column' => ''], $this->workspace))->toThrow(InvalidArgumentException::class, 'which column')
        ->and(fn (): array => runNode('table', ['operation' => 'explode', 'rows' => $people], $this->workspace))->toThrow(InvalidArgumentException::class, 'Unsupported');
})->with('people');

it('maps a value through a table, ignoring case, with a fallback', function (): void {
    $table = ['US' => 'North America', 'DE' => 'Europe'];

    expect(runNode('lookup', ['value' => ' us ', 'table' => $table], $this->workspace))->toBe(['result' => 'North America', 'matched' => true])
        ->and(runNode('lookup', ['value' => 'JP', 'table' => $table, 'fallback' => 'Rest of world'], $this->workspace))->toBe(['result' => 'Rest of world', 'matched' => false])
        ->and(runNode('lookup', ['value' => 'us', 'table' => $table, 'ignore_case' => false], $this->workspace))->toBe(['result' => null, 'matched' => false]);
});

it('masks the personal data it recognises and counts it, leaving ordinary numbers alone', function (): void {
    $output = runNode('pii_redact', ['text' => 'Mail ada@example.com or call +1 415 555 0132. Card 4242 4242 4242 4242, SSN 123-45-6789, from 203.0.113.9, key sk_live_abcdefghij1234567890.'], $this->workspace);
    $clean = 'Order 1234567890123 was 4242 4242 4242 4241 units, version 1.2.3, on 2026-11-01.';

    expect($output['text'])->toBe('Mail [EMAIL] or call [PHONE]. Card [CREDIT_CARD], SSN [SSN], from [IP], key [API_KEY].')
        ->and($output['counts'])->toBe(['api_key' => 1, 'email' => 1, 'credit_card' => 1, 'ssn' => 1, 'ip_address' => 1, 'phone' => 1])
        ->and($output)->toMatchArray(['found' => true, 'result' => 'redacted'])
        ->and(runNode('pii_redact', ['text' => $clean], $this->workspace))->toMatchArray(['text' => $clean, 'found' => false, 'result' => 'clean']);
});

it('masks only the kinds asked for, can use asterisks, and refuses a kind it cannot mask', function (): void {
    expect(runNode('pii_redact', ['text' => 'ada@example.com 123-45-6789', 'types' => ['email'], 'style' => 'mask'], $this->workspace)['text'])->toBe(str_repeat('*', 15).' 123-45-6789')
        ->and(fn (): array => runNode('pii_redact', ['text' => 'x', 'types' => ['passport']], $this->workspace))->toThrow(InvalidArgumentException::class, 'passport');
});

dataset('page', [<<<'HTML'
<!doctype html><html><head><title>Pricing — Acme</title><script>var secret = 1;</script><style>p{color:red}</style></head>
<body><nav><a href="/home">Home</a></nav>
<main><h1>Pricing</h1><p>Plans for <strong>every</strong> team, from <em>solo</em> to enterprise. Read <a href="/docs/plans">the docs</a> or <a href="javascript:alert(1)">this</a>.</p>
<ul><li>Free</li><li>Pro<ul><li>Teams</li></ul></li></ul>
<table><tr><th>Plan</th><th>Price</th></tr><tr><td>Free</td><td>$0</td></tr></table>
<p>This paragraph is here so the main area is long enough to be treated as the real content of the page by the reader: it carries more than two hundred characters of ordinary text, which is the threshold used.</p>
</main><footer>Footer text</footer></body></html>
HTML]);

it('turns html into readable text and markdown without scripts, menus or unsafe links', function (string $page): void {
    $output = runNode('html_to_text', ['html' => $page, 'base_url' => 'https://example.com/pricing/'], $this->workspace);

    expect($output['title'])->toBe('Pricing — Acme')
        ->and($output['markdown'])->toContain('# Pricing')
        ->and($output['markdown'])->toContain('**every**')
        ->and($output['markdown'])->toContain('*solo*')
        ->and($output['markdown'])->toContain('[the docs](https://example.com/docs/plans)')
        ->and($output['markdown'])->toContain("- Pro\n  - Teams")
        ->and($output['markdown'])->toContain('| Plan | Price |')
        ->and($output['markdown'])->not->toContain('javascript:')
        ->and($output['text'])->toContain('Plans for every team')
        ->and($output['text'])->not->toContain('secret')->not->toContain('color:red')->not->toContain('Footer text')->not->toContain('Home')
        ->and(runNode('html_to_text', ['html' => $page, 'main_content_only' => false], $this->workspace)['text'])->toContain('Footer text')->toContain('Home');
})->with('page');

it('picks elements off a page with a css selector, and refuses selectors it does not understand', function (): void {
    $document = HtmlDocument::parse('<div id="list"><a class="item big" href="/a">A</a><a class="item" href="/b">B</a><span class="item">C</span></div><a href="/c">D</a>', 'https://shop.test/');

    expect(array_column($document->select('a.item'), 'text'))->toBe(['A', 'B'])
        ->and(array_column($document->select('#list > .item'), 'text'))->toBe(['A', 'B', 'C'])
        ->and(array_column($document->select('a.big, span'), 'text'))->toBe(['A', 'C'])
        ->and($document->select('a[href="/b"]')[0]['href'])->toBe('https://shop.test/b')
        ->and($document->select('a[href^="/"]'))->toHaveCount(3)
        ->and(fn (): string => SelectorToXPath::convert('a:hover'))->toThrow(InvalidArgumentException::class)
        ->and(fn (): string => SelectorToXPath::convert('  '))->toThrow(InvalidArgumentException::class);
});

it('makes a pdf from markdown and from html without fetching remote or local files', function (): void {
    $markdown = runNode('pdf_create', ['content' => "# Report\n\n- one\n- two\n\n| a | b |\n|---|---|\n| 1 | 2 |", 'title' => 'Monthly Report', 'paper' => 'letter', 'orientation' => 'landscape'], $this->workspace);
    $html = runNode('pdf_create', ['content' => '<h1>Hi</h1><img src="http://203.0.113.5/x.png"><img src="file:///etc/passwd"><link rel="stylesheet" href="http://203.0.113.5/a.css">', 'format' => 'html'], $this->workspace);
    $unsafe = runNode('pdf_create', ['content' => 'Hello <script>alert(1)</script> [x](javascript:alert(1))'], $this->workspace);

    expect($markdown['file'])->toMatchArray(['filename' => 'monthly-report.pdf', 'mime_type' => 'application/pdf'])
        ->and(base64_decode((string) $markdown['file']['content_base64'], true))->toStartWith('%PDF-')
        ->and($html['file']['filename'])->toBe('document.pdf')
        ->and($unsafe['file']['mime_type'])->toBe('application/pdf')
        ->and(fn (): array => runNode('pdf_create', ['content' => '  '], $this->workspace))->toThrow(InvalidArgumentException::class, 'nothing to put');
    Http::assertNothingSent();
});

/**
 * Read every sheet of a made spreadsheet.
 *
 * @param  array<string, mixed>  $file
 *
 * @return array<string, array<int, array<int, mixed>>>
 */
function spreadsheetSheets(array $file): array
{
    $path = (string) tempnam(sys_get_temp_dir(), 'x');
    file_put_contents($path, base64_decode((string) $file['content_base64'], true));
    $book = IOFactory::load($path);
    File::delete($path);
    $sheets = [];

    foreach ($book->getAllSheets() as $sheet) {
        $sheets[$sheet->getTitle()] = $sheet->toArray(null, false, false, false);
    }

    return $sheets;
}

it('makes an excel file from objects, with every key as a column and formulas kept as text', function (): void {
    $output = runNode('spreadsheet_create', [
        'rows' => [['name' => 'Ada', 'age' => 36], ['name' => 'Bob', 'note' => '=WEBSERVICE("x")', 'tags' => ['a', 'b']]],
        'filename' => 'Weekly Export',
        'sheet_name' => 'People',
    ], $this->workspace);

    expect($output)->toMatchArray(['row_count' => 2, 'sheet_count' => 1])
        ->and($output['file'])->toMatchArray(['filename' => 'weekly-export.xlsx', 'mime_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
        ->and(spreadsheetSheets($output['file']))->toBe(['People' => [
            ['name', 'age', 'note', 'tags'],
            ['Ada', 36, null, null],
            ['Bob', null, '=WEBSERVICE("x")', '["a","b"]'],
        ]]);
});

it('makes one sheet per name, picks columns, and reads rows given as json text', function (): void {
    $sheets = runNode('spreadsheet_create', ['sheets' => ['Won' => [['deal' => 'A', 'value' => 10]], 'Lost' => [['deal' => 'B', 'value' => 5]]]], $this->workspace);
    $columns = runNode('spreadsheet_create', ['rows' => [['a' => 1, 'b' => 2, 'c' => 3]], 'columns' => ['c', 'a']], $this->workspace);
    $fromText = runNode('spreadsheet_create', ['rows' => '[{"a": 1}]'], $this->workspace);

    expect(spreadsheetSheets($sheets['file']))->toBe(['Won' => [['deal', 'value'], ['A', 10]], 'Lost' => [['deal', 'value'], ['B', 5]]])
        ->and($sheets['sheet_count'])->toBe(2)
        ->and($sheets['file']['filename'])->toBe('spreadsheet.xlsx')
        ->and(array_first(spreadsheetSheets($columns['file'])))->toBe([['c', 'a'], [3, 1]])
        ->and(array_first(spreadsheetSheets($fromText['file'])))->toBe([['a'], [1]]);
});

it('refuses a spreadsheet with no rows or rows that are not a list', function (): void {
    expect(fn (): array => runNode('spreadsheet_create', ['rows' => []], $this->workspace))->toThrow(InvalidArgumentException::class, 'no rows')
        ->and(fn (): array => runNode('spreadsheet_create', ['rows' => 'not json'], $this->workspace))->toThrow(InvalidArgumentException::class, 'as a list')
        ->and(fn (): array => runNode('spreadsheet_create', ['rows' => ['Sheet' => 'x']], $this->workspace))->toThrow(InvalidArgumentException::class, 'must be a list');
});

it('makes a word document from markdown with the title as its first heading, and refuses an empty one', function (): void {
    $output = runNode('word_create', ['content' => "Intro <script>x</script>\n\n- one\n- [ ] two\n\n| a | b |\n|---|---|\n| 1 | 2 |", 'title' => 'Project Proposal'], $this->workspace);
    $read = runNode('document_read', ['file' => $output['file']], $this->workspace);

    expect($output['file'])->toMatchArray(['filename' => 'project-proposal.docx', 'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'])
        ->and($read['text'])->toStartWith('# Project Proposal')
        ->and($read['text'])->toContain('Intro')
        ->and($read['text'])->not->toContain('<script>')
        ->and($read['text'])->toContain('| 1 | 2 |')
        ->and(fn (): array => runNode('word_create', ['content' => ' '], $this->workspace))->toThrow(InvalidArgumentException::class, 'nothing to put');
});

it('reads a word file as light markdown: headings, list items, tables and its saved title', function (): void {
    $word = new PhpWord;
    $word->getDocInfo()->setTitle('Quarterly Plan');
    $word->addTitleStyle(1, ['bold' => true]);
    $section = $word->addSection();
    $section->addTitle('Goals', 1);
    $section->addText('Grow revenue.');
    $section->addListItem('Hire two people');
    $table = $section->addTable();
    $table->addRow();
    $table->addCell()->addText('Owner');
    $table->addCell()->addText('Due');
    $table->addRow();
    $table->addCell()->addText('Ada');
    $table->addCell()->addText('Q3');
    $path = (string) tempnam(sys_get_temp_dir(), 'w');
    WordIOFactory::createWriter($word, 'Word2007')->save($path);
    $base64 = base64_encode((string) file_get_contents($path));
    File::delete($path);

    $output = runNode('document_read', ['file' => ['content_base64' => $base64, 'filename' => 'plan.docx', 'mime_type' => 'application/octet-stream']], $this->workspace);

    expect($output)->toMatchArray(['format' => 'docx', 'title' => 'Quarterly Plan', 'truncated' => false])
        ->and($output['text'])->toBe("# Goals\n\nGrow revenue.\n\n- Hire two people\n\n| Owner | Due |\n| --- | --- |\n| Ada | Q3 |")
        ->and($output['word_count'])->toBe(10);
});

it('reads an opendocument text file and a powerpoint deck', function (): void {
    $word = new PhpWord;
    $word->addTitleStyle(2, ['bold' => true]);
    $section = $word->addSection();
    $section->addTitle('Notes', 2);
    $section->addText('First line.');
    $path = (string) tempnam(sys_get_temp_dir(), 'o');
    WordIOFactory::createWriter($word, 'ODText')->save($path);
    $odt = base64_encode((string) file_get_contents($path));

    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('ppt/presentation.xml', '<p:presentation xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"/>');
    $slide = fn (string $body): string => '<p:sld xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"><p:cSld><p:spTree>'.$body.'</p:spTree></p:cSld></p:sld>';
    $zip->addFromString('ppt/slides/slide2.xml', $slide('<p:sp><p:txBody><a:p><a:r><a:t>Next steps</a:t></a:r></a:p></p:txBody></p:sp>'));
    $zip->addFromString('ppt/slides/slide1.xml', $slide('<p:sp><p:txBody><a:p><a:r><a:t>Welcome</a:t></a:r></a:p><a:p><a:r><a:t>to the </a:t></a:r><a:r><a:t>deck</a:t></a:r></a:p></p:txBody></p:sp>'));
    $zip->close();
    $pptx = base64_encode((string) file_get_contents($path));
    File::delete($path);

    $fromOdt = runNode('document_read', ['file_base64' => $odt, 'mime_type' => 'application/vnd.oasis.opendocument.text'], $this->workspace);

    expect($fromOdt['format'])->toBe('odt')
        ->and($fromOdt['text'])->toContain('## Notes')
        ->and($fromOdt['text'])->toContain('First line.')
        ->and(runNode('document_read', ['file_base64' => $pptx, 'mime_type' => 'application/zip'], $this->workspace))
        ->toMatchArray(['format' => 'pptx', 'title' => 'Slide 1', 'text' => "## Slide 1\n\nWelcome\nto the deck\n\n## Slide 2\n\nNext steps"]);
});

it('reads html as markdown without running it, and plain text as it is', function (): void {
    $html = runNode('document_read', ['file_base64' => base64_encode('<html><head><title>Hi</title><script>alert(1)</script></head><body><h1>Hello</h1><p>World</p></body></html>'), 'mime_type' => 'text/html'], $this->workspace);

    expect($html)->toMatchArray(['format' => 'html', 'title' => 'Hi'])
        ->and($html['text'])->toContain('# Hello')
        ->and($html['text'])->not->toContain('alert')
        ->and(runNode('document_read', ['file' => ['content_base64' => base64_encode("\xEF\xBB\xBFline one\nline two"), 'filename' => 'notes.md']], $this->workspace))
        ->toMatchArray(['format' => 'text', 'text' => "line one\nline two", 'word_count' => 4]);
});

it('sends pdfs and binary files to ai read file, and refuses a damaged office file', function (): void {
    expect(fn (): array => runNode('document_read', ['file_base64' => base64_encode("%PDF-1.4\n%%EOF"), 'mime_type' => 'application/pdf'], $this->workspace))->toThrow(InvalidArgumentException::class, 'AI Read File')
        ->and(fn (): array => runNode('document_read', ['file_base64' => base64_encode("\x89PNG\r\n\x1a\n\x00\x00\xff\xfe"), 'mime_type' => 'image/png'], $this->workspace))->toThrow(InvalidArgumentException::class, 'AI Read File')
        ->and(fn (): array => runNode('document_read', ['file_base64' => base64_encode('PK not really a zip'), 'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'], $this->workspace))->toThrow(InvalidArgumentException::class, 'damaged');
});

it('saves and reads a value, keeping each store apart, and says when it is missing', function (): void {
    runNode('data_store', ['operation' => 'set', 'key' => 'last-id', 'value' => ['id' => 42]], $this->workspace);
    runNode('data_store', ['operation' => 'set', 'key' => 'last-id', 'value' => 'side', 'store' => 'other'], $this->workspace);

    expect(runNode('data_store', ['operation' => 'get', 'key' => 'last-id'], $this->workspace))->toMatchArray(['value' => ['id' => 42], 'found' => true, 'result' => 'found'])
        ->and(runNode('data_store', ['operation' => 'get', 'key' => 'last-id', 'store' => 'other'], $this->workspace)['value'])->toBe('side')
        ->and(runNode('data_store', ['operation' => 'get', 'key' => 'nope'], $this->workspace))->toMatchArray(['value' => null, 'found' => false, 'result' => 'missing']);
});

it('claims a name only the first time, and lets an expired claim be taken again', function (): void {
    WorkspaceDataEntry::query()->create(['workspace_id' => $this->workspace->id, 'store' => 'default', 'key' => 'old', 'value' => 'stale', 'expires_at' => now()->subMinute()]);

    expect(runNode('data_store', ['operation' => 'claim', 'key' => 'order:1001'], $this->workspace))->toMatchArray(['is_new' => true, 'result' => 'new'])
        ->and(runNode('data_store', ['operation' => 'claim', 'key' => 'order:1001'], $this->workspace))->toMatchArray(['is_new' => false, 'result' => 'seen'])
        ->and(runNode('data_store', ['operation' => 'get', 'key' => 'old'], $this->workspace)['found'])->toBeFalse()
        ->and(runNode('data_store', ['operation' => 'claim', 'key' => 'old'], $this->workspace)['is_new'])->toBeTrue()
        ->and(WorkspaceDataEntry::query()->where('workspace_id', $this->workspace->id)->count())->toBe(2);
});

it('forgets a value after the days it was given', function (): void {
    runNode('data_store', ['operation' => 'set', 'key' => 'temp', 'value' => 1, 'expires_in_days' => 2], $this->workspace);

    expect(WorkspaceDataEntry::query()->where('key', 'temp')->sole()->expires_at?->isBetween(now()->addDay(), now()->addDays(3)))->toBeTrue();
});

it('adds to a number from zero and appends to a list up to its cap, refusing the wrong kind of value', function (): void {
    runNode('data_store', ['operation' => 'increment', 'key' => 'count'], $this->workspace);
    runNode('data_store', ['operation' => 'increment', 'key' => 'count', 'amount' => 4], $this->workspace);
    runNode('data_store', ['operation' => 'set', 'key' => 'text', 'value' => 'hello'], $this->workspace);
    runNode('data_store', ['operation' => 'append', 'key' => 'seen', 'value' => 'a'], $this->workspace);
    WorkspaceDataEntry::query()->create(['workspace_id' => $this->workspace->id, 'store' => 'default', 'key' => 'full', 'value' => range(1, DataStoreNode::MAX_LIST_ITEMS)]);

    expect(runNode('data_store', ['operation' => 'increment', 'key' => 'count', 'amount' => -2], $this->workspace)['value'])->toBe(3)
        ->and(runNode('data_store', ['operation' => 'append', 'key' => 'seen', 'value' => 'b'], $this->workspace))->toMatchArray(['value' => ['a', 'b'], 'count' => 2])
        ->and(fn (): array => runNode('data_store', ['operation' => 'increment', 'key' => 'text'], $this->workspace))->toThrow(RuntimeException::class)
        ->and(fn (): array => runNode('data_store', ['operation' => 'append', 'key' => 'text', 'value' => 'x'], $this->workspace))->toThrow(RuntimeException::class)
        ->and(fn (): array => runNode('data_store', ['operation' => 'append', 'key' => 'full', 'value' => 'x'], $this->workspace))->toThrow(RuntimeException::class, 'full');
});

it('deletes a value and lists names by a literal prefix', function (): void {
    foreach (['a:1', 'a:2', 'b:1', 'a%x'] as $key) {
        runNode('data_store', ['operation' => 'set', 'key' => $key, 'value' => 1], $this->workspace);
    }

    expect(runNode('data_store', ['operation' => 'delete', 'key' => 'a:1'], $this->workspace)['deleted'])->toBeTrue()
        ->and(runNode('data_store', ['operation' => 'delete', 'key' => 'a:1'], $this->workspace)['deleted'])->toBeFalse()
        ->and(runNode('data_store', ['operation' => 'list_keys', 'prefix' => 'a:'], $this->workspace)['keys'])->toBe(['a:2'])
        ->and(runNode('data_store', ['operation' => 'list_keys', 'prefix' => 'a%'], $this->workspace)['keys'])->toBe(['a%x']);
});

it('refuses a missing name, a bad store name, an oversized value and an unknown operation', function (): void {
    expect(fn (): array => runNode('data_store', ['operation' => 'set', 'key' => '  ', 'value' => 1], $this->workspace))->toThrow(InvalidArgumentException::class, 'Give the value a name')
        ->and(fn (): array => runNode('data_store', ['operation' => 'set', 'key' => str_repeat('k', 256), 'value' => 1], $this->workspace))->toThrow(InvalidArgumentException::class, 'too long')
        ->and(fn (): array => runNode('data_store', ['operation' => 'set', 'key' => 'k', 'value' => 1, 'store' => 'bad store!'], $this->workspace))->toThrow(InvalidArgumentException::class, 'store name')
        ->and(fn (): array => runNode('data_store', ['operation' => 'set', 'key' => 'big', 'value' => str_repeat('a', DataStoreNode::MAX_VALUE_BYTES + 1)], $this->workspace))->toThrow(InvalidArgumentException::class, 'too large')
        ->and(fn (): array => runNode('data_store', ['operation' => 'explode', 'key' => 'k'], $this->workspace))->toThrow(InvalidArgumentException::class, 'Unsupported');
});

it('stops saving new names once the workspace store is full, but still updates an existing one', function (): void {
    $now = now();

    foreach (array_chunk(range(0, DataStoreNode::MAX_ENTRIES - 1), 1000) as $chunk) {
        WorkspaceDataEntry::query()->insert(array_map(fn (int $i): array => ['id' => (string) Str::uuid7(), 'workspace_id' => $this->workspace->id, 'store' => 'default', 'key' => "k{$i}", 'value' => '1', 'created_at' => $now, 'updated_at' => $now], $chunk));
    }

    expect(fn (): array => runNode('data_store', ['operation' => 'set', 'key' => 'one-too-many', 'value' => 1], $this->workspace))->toThrow(RuntimeException::class, 'full')
        ->and(runNode('data_store', ['operation' => 'set', 'key' => 'k0', 'value' => 2], $this->workspace)['value'])->toBe(2);
});

it('declares which data store operations only read, which write and which destroy', function (): void {
    $node = resolve(DataStoreNode::class);

    expect($node->effect(['operation' => 'get']))->toBe(ActionEffect::Read)
        ->and($node->effect(['operation' => 'list_keys']))->toBe(ActionEffect::Read)
        ->and($node->effect(['operation' => 'set']))->toBe(ActionEffect::Write)
        ->and($node->effect(['operation' => 'delete']))->toBe(ActionEffect::Destructive);
});
