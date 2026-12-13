<?php

declare(strict_types=1);

use Nyholm\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Rules\Rule;
use Shieldon\Core\Storage\Pdo\Database;
use Shieldon\Core\Storage\Pdo\PdoRuleRepository;
use Shieldon\Core\Storage\Pdo\PdoSchema;
use Shieldon\Tests\Core\Fakes\FakeCloudflare;

/*
 * Runs the edge firewall example of docs/3.x/without-laravel.md as it is
 * written, with the Guzzle client swapped for a PSR-18 client that answers
 * as Cloudflare.
 */

function readmeEdgeExample(): string
{
    $readme = (string) file_get_contents(__DIR__.'/../../docs/3.x/without-laravel.md');
    $marker = '<!-- tests/Core/PlainPhpEdgeTest.php runs this example. -->';
    $start = strpos($readme, $marker);

    expect($start)->not->toBeFalse();

    $code = substr($readme, $start + strlen($marker));
    $code = substr($code, strpos($code, "```php\n") + 7);
    $code = substr($code, 0, (int) strpos($code, "\n```"));
    $swapped = str_replace(
        ["new Client(['timeout' => 10, 'allow_redirects' => false])", 'new HttpFactory;'],
        ['$client', 'new \Nyholm\Psr7\Factory\Psr17Factory;'],
        $code,
    );

    expect($swapped)->not->toBe($code);

    return $swapped;
}

function runReadmeEdgeExample(PdoRuleRepository $rules, ClientInterface $client, array $argv, array $config = ['ip_allow' => ['127.0.0.1', '5.5.5.5']]): string
{
    ob_start();

    try {
        eval(readmeEdgeExample());
    } finally {
        $output = (string) ob_get_clean();
    }

    return $output;
}

beforeEach(function () {
    $this->clock = new FrozenClock(1_765_000_000);
    $db = new Database(new PDO('sqlite::memory:'));
    (new PdoSchema($db))->create();
    $this->rules = new PdoRuleRepository($db, $this->clock);

    $this->cloudflare = new FakeCloudflare;
    $this->cloudflare->pendingPolls = 0;
    $cloudflare = $this->cloudflare;
    $this->client = new class($cloudflare) implements ClientInterface
    {
        public function __construct(private FakeCloudflare $cloudflare) {}

        public function sendRequest(RequestInterface $request): ResponseInterface
        {
            $headers = array_map(fn (array $values) => implode(', ', $values), $request->getHeaders());
            $answer = $this->cloudflare->send('Cloudflare', $request->getMethod(), (string) $request->getUri(), $headers, (string) $request->getBody());

            return new Response($answer->status, $answer->headers, $answer->body);
        }
    };

    putenv('SHIELDON_CLOUDFLARE_API_TOKEN='.FakeCloudflare::TOKEN);
    putenv('SHIELDON_CLOUDFLARE_ACCOUNT_ID='.FakeCloudflare::ACCOUNT);
    putenv('SHIELDON_CLOUDFLARE_LIST_ID='.FakeCloudflare::LIST);
});

afterEach(function () {
    putenv('SHIELDON_CLOUDFLARE_API_TOKEN');
    putenv('SHIELDON_CLOUDFLARE_ACCOUNT_ID');
    putenv('SHIELDON_CLOUDFLARE_LIST_ID');
});

it('pushes the permanent bans to Cloudflare, leaving out the protected ones', function () {
    $now = $this->clock->now();
    $this->rules->save(Rule::deny('1.1.1.1', Reason::ManualBan, $now));
    $this->rules->save(Rule::deny('8.8.8.8', Reason::SecondlyLimit, $now->modify('-1 minute')));
    $this->rules->save(Rule::deny('198.51.100.10', Reason::ManualBan, $now));
    $this->rules->save(Rule::deny('5.5.5.5', Reason::ManualBan, $now));
    $this->rules->save(Rule::temporaryDeny('9.9.9.9', Reason::SecondlyLimit, $now, $now->modify('+1 hour')));
    $this->cloudflare->seed(['4.4.4.4']);

    $dry = runReadmeEdgeExample($this->rules, $this->client, ['shieldon-edge.php', '--dry-run']);

    expect($dry)->toBe("cloudflare (Cloudflare): dry run, would add 2 and remove 1, 0 unchanged; left out: 1 reserved, 1 allowed\n")
        ->and($this->cloudflare->ips())->toBe(['4.4.4.4']);

    $run = runReadmeEdgeExample($this->rules, $this->client, ['shieldon-edge.php']);

    expect($run)->toBe("cloudflare (Cloudflare): 2 added, 1 removed, 0 unchanged; left out: 1 reserved, 1 allowed\n")
        ->and($this->cloudflare->ips())->toBe(['1.1.1.1', '8.8.8.8']);
});

it('reports a failure with the token redacted, and pushes nothing without settings', function () {
    $this->rules->save(Rule::deny('1.1.1.1', Reason::ManualBan, $this->clock->now()));
    putenv('SHIELDON_CLOUDFLARE_API_TOKEN=wrong-token');

    expect(runReadmeEdgeExample($this->rules, $this->client, ['shieldon-edge.php']))
        ->toBe("cloudflare (Cloudflare): 0 added, 0 removed, 0 unchanged; failed: Cloudflare answered with HTTP 403: 10000 Authentication error\n");

    putenv('SHIELDON_CLOUDFLARE_API_TOKEN');
    putenv('SHIELDON_CLOUDFLARE_ACCOUNT_ID');
    putenv('SHIELDON_CLOUDFLARE_LIST_ID');

    expect(runReadmeEdgeExample($this->rules, $this->client, ['shieldon-edge.php']))->toBe('')
        ->and($this->cloudflare->requests)->toHaveCount(1);
});
