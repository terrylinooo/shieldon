<?php

declare(strict_types=1);

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Client\RequestExceptionInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\StreamInterface;
use Shieldon\Core\Alerts\Alert;
use Shieldon\Core\Alerts\AlertFailed;
use Shieldon\Core\Alerts\DiscordWebhookSender;
use Shieldon\Core\Alerts\InvalidAlertSetting;
use Shieldon\Core\Alerts\Psr18WebhookPoster;
use Shieldon\Core\Alerts\Secret;
use Shieldon\Core\Alerts\SlackWebhookSender;
use Shieldon\Core\Alerts\TelegramBotSender;
use Shieldon\Core\Contracts\WebhookPoster;
use Shieldon\Core\Enums\AlertKind;
use Shieldon\Tests\Core\Fakes\FakeHttpClient;

const SLACK_URL = 'https://hooks.slack.com/services/T000/B000/secret-slack';
const DISCORD_URL = 'https://discord.com/api/webhooks/123/secret-discord';
const TELEGRAM_TOKEN = '123456:secret-telegram_TOKEN';

function webhookClient(FakeHttpClient $client): Psr18WebhookPoster
{
    $factory = new Psr17Factory;

    return new Psr18WebhookPoster($client, $factory, $factory);
}

function sampleAlert(): Alert
{
    return new Alert(AlertKind::BanEscalated, 'Site: 192.0.2.1 is now banned for good', 'A <b>visitor</b> & *friends* @everyone', ['IP address' => '192.0.2.1'], '192.0.2.1');
}

it('posts a Slack message in plain text blocks, with markup escaped in the notification text', function () {
    $client = new FakeHttpClient;

    (new SlackWebhookSender(webhookClient($client), SLACK_URL))->send(sampleAlert());

    $request = $client->requests[0];

    expect($request->getMethod())->toBe('POST')
        ->and((string) $request->getUri())->toBe(SLACK_URL)
        ->and($request->getHeaderLine('Content-Type'))->toBe('application/json')
        ->and($client->lastJson())->toBe([
            'text' => "Site: 192.0.2.1 is now banned for good\nA &lt;b&gt;visitor&lt;/b&gt; &amp; *friends* @everyone\nIP address: 192.0.2.1",
            'blocks' => [
                ['type' => 'header', 'text' => ['type' => 'plain_text', 'text' => 'Site: 192.0.2.1 is now banned for good', 'emoji' => false]],
                ['type' => 'section', 'text' => ['type' => 'plain_text', 'text' => "A <b>visitor</b> & *friends* @everyone\nIP address: 192.0.2.1", 'emoji' => false]],
            ],
            'unfurl_links' => false,
            'unfurl_media' => false,
        ]);
});

it('leaves out the Slack blocks that would have no text and keeps the rest within Slack\'s limits', function () {
    expect(SlackWebhookSender::payload(new Alert(null, '', '')))->toBe(['text' => "\n", 'unfurl_links' => false, 'unfurl_media' => false])
        ->and(SlackWebhookSender::payload(new Alert(null, 'S', " \n"))['blocks'])->toHaveCount(1);

    $blocks = SlackWebhookSender::payload(new Alert(null, str_repeat('s', 200), str_repeat('i', 4000)))['blocks'];

    expect(mb_strlen($blocks[0]['text']['text']))->toBe(SlackWebhookSender::HEADER_LENGTH)
        ->and(mb_strlen($blocks[1]['text']['text']))->toBe(SlackWebhookSender::SECTION_LENGTH);
});

it('posts a Discord message that pings no one and previews no links, with Markdown escaped', function () {
    $client = new FakeHttpClient;

    (new DiscordWebhookSender(webhookClient($client), DISCORD_URL))->send(sampleAlert());

    expect((string) $client->requests[0]->getUri())->toBe(DISCORD_URL)
        ->and($client->lastJson())->toBe([
            'content' => "**Site: 192.0.2.1 is now banned for good**\nA \\<b\\>visitor\\</b\\> & \\*friends\\* @everyone\nIP address: 192.0.2.1",
            'allowed_mentions' => ['parse' => []],
            'flags' => DiscordWebhookSender::SUPPRESS_EMBEDS,
        ]);
});

it('escapes Discord headings, lists and tags', function (string $intro, string $escaped) {
    $content = DiscordWebhookSender::payload(new Alert(null, 'S', $intro))['content'];

    expect($content)->toBe("**S**\n".$escaped);
})->with([
    'heading' => ['# Big', '\\# Big'],
    'small text' => ['-# small', '\\-# small'],
    'list' => ["- one\n  + two", "\\- one\n  \\+ two"],
    'ordered list' => ['12. twelve', '12\\. twelve'],
    'mention and timestamp' => ['hi <@123> at <t:1700000000>', 'hi \\<@123\\> at \\<t:1700000000\\>'],
    'not at the start of a line' => ['a - b # c 1. d', 'a - b # c 1. d'],
    'links left whole' => ['Site: https://my_site.example/a*b and http://x.example/_y_ *z*', 'Site: https://my_site.example/a*b and http://x.example/_y_ \\*z\\*'],
    'a link ends at a tag' => ['see https://a_b.example<@1>', 'see https://a_b.example\\<@1\\>'],
]);

it('cuts a long Discord subject before setting it in bold, so it stays bold', function () {
    $content = DiscordWebhookSender::payload(new Alert(null, str_repeat('s', 3000), 'intro'))['content'];

    expect($content)->toBe('**'.str_repeat('s', DiscordWebhookSender::SUBJECT_LENGTH - 1)."…**\nintro");
});

it('keeps Slack, Discord and Telegram messages within their limits', function () {
    $long = new Alert(null, 'S', str_repeat('x', 50000));

    expect(mb_strlen(SlackWebhookSender::payload($long)['text']))->toBe(SlackWebhookSender::MAX_LENGTH)
        ->and(mb_strlen(DiscordWebhookSender::payload($long)['content']))->toBe(DiscordWebhookSender::MAX_LENGTH)
        ->and(mb_strlen(TelegramBotSender::payload($long, '-1001')['text']))->toBe(TelegramBotSender::MAX_LENGTH);
});

it('sends a Telegram message as plain text through the bot API', function () {
    $client = new FakeHttpClient;

    (new TelegramBotSender(webhookClient($client), TELEGRAM_TOKEN, '-100123'))->send(sampleAlert());

    expect((string) $client->requests[0]->getUri())->toBe('https://api.telegram.org/bot'.TELEGRAM_TOKEN.'/sendMessage')
        ->and($client->lastJson())->toBe([
            'chat_id' => '-100123',
            'text' => sampleAlert()->text(),
            'link_preview_options' => ['is_disabled' => true],
        ]);
});

it('accepts a public channel name as the Telegram chat', function () {
    $client = new FakeHttpClient;

    (new TelegramBotSender(webhookClient($client), TELEGRAM_TOKEN, '@shieldon_alerts'))->send(sampleAlert());

    expect($client->lastJson()['chat_id'])->toBe('@shieldon_alerts');
});

it('refuses malformed settings without quoting them, naming the setting', function (Closure $build, string $message, string $key) {
    try {
        $build(webhookClient(new FakeHttpClient));
        $this->fail('No exception thrown.');
    } catch (InvalidAlertSetting $e) {
        expect($e)->toBeInstanceOf(InvalidArgumentException::class)
            ->and($e->getMessage())->toBe($message)
            ->and($e->key)->toBe($key)
            ->and($e->getMessage())->not->toContain('secret');
    }
})->with([
    'slack over http' => [fn (WebhookPoster $http) => new SlackWebhookSender($http, 'http://hooks.slack.com/secret'), 'The Slack webhook URL must be an https URL.', 'slack_webhook_url'],
    'slack without host' => [fn (WebhookPoster $http) => new SlackWebhookSender($http, 'https:///secret'), 'The Slack webhook URL must be an https URL.', 'slack_webhook_url'],
    'discord not a URL' => [fn (WebhookPoster $http) => new DiscordWebhookSender($http, 'secret'), 'The Discord webhook URL must be an https URL.', 'discord_webhook_url'],
    'telegram token' => [fn (WebhookPoster $http) => new TelegramBotSender($http, 'secret token', '1'), 'The Telegram bot token must look like "123456:ABC-DEF...".', 'telegram_bot_token'],
    'telegram chat' => [fn (WebhookPoster $http) => new TelegramBotSender($http, TELEGRAM_TOKEN, 'secret chat'), 'The Telegram chat id must be a number or a public channel\'s "@name".', 'telegram_chat_id'],
    'telegram name too short' => [fn (WebhookPoster $http) => new TelegramBotSender($http, TELEGRAM_TOKEN, '@abcd'), 'The Telegram chat id must be a number or a public channel\'s "@name".', 'telegram_chat_id'],
    'telegram API over http' => [fn (WebhookPoster $http) => new TelegramBotSender($http, TELEGRAM_TOKEN, '1', 'http://secret.example'), 'The Telegram Bot API URL must be an https URL.', 'telegram_api_base'],
    'telegram API with credentials' => [fn (WebhookPoster $http) => new TelegramBotSender($http, TELEGRAM_TOKEN, '1', 'https://user:secret@proxy.example'), 'The Telegram Bot API URL must not carry a user name or password; put the credentials in the HTTP client instead.', 'telegram_api_base'],
    'slack with a user name' => [fn (WebhookPoster $http) => new SlackWebhookSender($http, 'https://secret@hooks.slack.com/services/T0/B0/x'), 'The Slack webhook URL must not carry a user name or password; put the credentials in the HTTP client instead.', 'slack_webhook_url'],
]);

it('reports failures without the URL or token', function (Closure $send, Response|Throwable $answer, string $message) {
    try {
        $send(webhookClient(new FakeHttpClient($answer)));
        $this->fail('No exception thrown.');
    } catch (AlertFailed $e) {
        expect($e->getMessage())->toBe($message)
            ->and($e->getPrevious())->toBeNull()
            ->and($e->getMessage())->not->toContain('secret');
    }
})->with([
    'slack status' => [fn (WebhookPoster $http) => (new SlackWebhookSender($http, SLACK_URL))->send(sampleAlert()), new Response(404), 'Slack answered with HTTP 404.'],
    'discord redirect' => [fn (WebhookPoster $http) => (new DiscordWebhookSender($http, DISCORD_URL))->send(sampleAlert()), new Response(302), 'Discord answered with HTTP 302.'],
    'telegram network' => [
        fn (WebhookPoster $http) => (new TelegramBotSender($http, TELEGRAM_TOKEN, '1'))->send(sampleAlert()),
        new class('Could not reach https://api.telegram.org/bot'.TELEGRAM_TOKEN) extends RuntimeException implements ClientExceptionInterface {},
        'Telegram could not be reached.',
    ],
    'network error' => [
        fn (WebhookPoster $http) => (new SlackWebhookSender($http, SLACK_URL))->send(sampleAlert()),
        new class('cURL error 6: Could not resolve host for '.SLACK_URL) extends RuntimeException implements NetworkExceptionInterface
        {
            public function getRequest(): RequestInterface
            {
                return (new Psr17Factory)->createRequest('POST', SLACK_URL);
            }
        },
        'Slack could not be reached (network error).',
    ],
    'request refused' => [
        fn (WebhookPoster $http) => (new DiscordWebhookSender($http, DISCORD_URL))->send(sampleAlert()),
        new class('Invalid request to '.DISCORD_URL) extends RuntimeException implements RequestExceptionInterface
        {
            public function getRequest(): RequestInterface
            {
                return (new Psr17Factory)->createRequest('POST', DISCORD_URL);
            }
        },
        'Discord could not be reached (request refused by the HTTP client).',
    ],
    'named exception' => [
        fn (WebhookPoster $http) => (new TelegramBotSender($http, TELEGRAM_TOKEN, '1'))->send(sampleAlert()),
        new UnexpectedValueException('TLS failed for https://api.telegram.org/bot'.TELEGRAM_TOKEN),
        'Telegram could not be reached (UnexpectedValueException).',
    ],
]);

it('reads only the start of an error answer', function () {
    // Read whole, the second line would make it a page rather than a one-line explanation.
    $body = str_repeat('y', Psr18WebhookPoster::MAX_ERROR_BODY)."\nsecond line";

    try {
        webhookClient(new FakeHttpClient(new Response(502, [], $body)))->post('Slack', SLACK_URL, []);
        $this->fail('No exception thrown.');
    } catch (AlertFailed $e) {
        expect($e->getMessage())->toBe('Slack answered with HTTP 502: '.str_repeat('y', AlertFailed::MAX_DETAIL - 1).'…');
    }
});

it('reports a refusal whose answer cannot be read', function (StreamInterface $stream) {
    try {
        webhookClient(new FakeHttpClient((new Response(500))->withBody($stream)))->post('Slack', SLACK_URL, []);
        $this->fail('No exception thrown.');
    } catch (AlertFailed $e) {
        expect($e->getMessage())->toBe('Slack answered with HTTP 500.');
    }
})->with([
    'not readable' => fn () => Mockery::mock(StreamInterface::class, ['isReadable' => false]),
    'failing' => function () {
        $stream = Mockery::mock(StreamInterface::class, ['isReadable' => true, 'eof' => false]);
        $stream->allows('read')->andThrow(new RuntimeException('Stream is detached'));

        return $stream;
    },
]);

it('reads an error answer that arrives in pieces', function (array $chunks, bool $endsWithEof, string $message) {
    $stream = Mockery::mock(StreamInterface::class, ['isReadable' => true]);
    $eof = array_fill(0, count($chunks), false);
    $stream->allows('eof')->andReturn(...($endsWithEof ? [...$eof, true] : [...$eof, false]));
    $stream->allows('read')->andReturn(...($endsWithEof ? $chunks : [...$chunks, '']));

    try {
        webhookClient(new FakeHttpClient((new Response(400))->withBody($stream)))->post('Telegram', SLACK_URL, []);
        $this->fail('No exception thrown.');
    } catch (AlertFailed $e) {
        expect($e->getMessage())->toBe($message);
    }
})->with([
    'until the end' => [['{"description":"Bad ', 'Request: chat not found"}'], true, 'Telegram answered with HTTP 400: Bad Request: chat not found'],
    'until an empty read' => [['invalid', '_token'], false, 'Telegram answered with HTTP 400: invalid_token'],
]);

it('stops reading an error answer at its limit', function () {
    $stream = Mockery::mock(StreamInterface::class, ['isReadable' => true, 'eof' => false]);
    $stream->expects('read')->with(Psr18WebhookPoster::MAX_ERROR_BODY)->andReturn(str_repeat('a', 4000));
    $stream->expects('read')->with(Psr18WebhookPoster::MAX_ERROR_BODY - 4000)->andReturn(str_repeat('b', Psr18WebhookPoster::MAX_ERROR_BODY - 4000));

    try {
        webhookClient(new FakeHttpClient((new Response(500))->withBody($stream)))->post('Slack', SLACK_URL, []);
        $this->fail('No exception thrown.');
    } catch (AlertFailed $e) {
        expect($e->getMessage())->toStartWith('Slack answered with HTTP 500: aaa');
    }
});

it('names the channel of a failure', function () {
    $e = AlertFailed::status('Slack', 500);

    expect($e->channel)->toBe('Slack');
});

it('reports a request that cannot be built without the URL', function () {
    $requests = new class implements RequestFactoryInterface
    {
        public function createRequest(string $method, $uri): RequestInterface
        {
            throw new InvalidArgumentException('Unable to parse URI: '.$uri);
        }
    };

    try {
        (new Psr18WebhookPoster(new FakeHttpClient, $requests, new Psr17Factory))->post('Slack', SLACK_URL, []);
        $this->fail('No exception thrown.');
    } catch (AlertFailed $e) {
        expect($e->getMessage())->toBe('Slack: the request could not be built; check the webhook URL or token.');
    }
});

it('posts to a Telegram Bot API server of your own', function () {
    $client = new FakeHttpClient;

    (new TelegramBotSender(webhookClient($client), TELEGRAM_TOKEN, '@abcde', 'https://tg.example.com/'))->send(sampleAlert());

    expect((string) $client->requests[0]->getUri())->toBe('https://tg.example.com/bot'.TELEGRAM_TOKEN.'/sendMessage');
});

it('counts the Telegram limit in UTF-16 code units, as Telegram does', function () {
    $text = TelegramBotSender::payload(new Alert(null, 'S', str_repeat('🔥', 3000)), '1')['text'];

    expect(strlen((string) mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')) / 2)->toBeLessThanOrEqual(TelegramBotSender::MAX_LENGTH)
        ->and($text)->toEndWith('🔥…');
});

it('leaves no half entity where Slack\'s limit cuts the notification text', function (int $xs, string $end) {
    // "S" and its newline take 2 characters; 39,999 are kept before the "…".
    $text = SlackWebhookSender::payload(new Alert(null, 'S', str_repeat('x', $xs).'&&&'))['text'];

    expect($text)->toEndWith($end)
        ->and(mb_strlen($text))->toBeLessThanOrEqual(SlackWebhookSender::MAX_LENGTH);
})->with([
    'inside an entity' => [SlackWebhookSender::MAX_LENGTH - 6, 'x…'],
    'after a whole entity' => [SlackWebhookSender::MAX_LENGTH - 8, 'x&amp;…'],
]);

it('leaves no lone backslash where Discord\'s limit cuts an escape', function () {
    // "**S**" and its newline take 6 characters; the cut falls inside the first escaped "*".
    $intro = str_repeat('x', DiscordWebhookSender::MAX_LENGTH - 8).'*****';
    $content = DiscordWebhookSender::payload(new Alert(null, 'S', $intro))['content'];

    expect($content)->toEndWith('x…')
        ->and(mb_strlen($content))->toBeLessThanOrEqual(DiscordWebhookSender::MAX_LENGTH);
});

it('keeps an escaped backslash whole where Discord\'s limit cuts after it', function () {
    $intro = str_repeat('x', DiscordWebhookSender::MAX_LENGTH - 9).'\\\\\\';
    $content = DiscordWebhookSender::payload(new Alert(null, 'S', $intro))['content'];

    expect($content)->toEndWith('x\\\\…');
});

it('reports a payload that cannot be encoded as a request that cannot be built', function () {
    try {
        webhookClient(new FakeHttpClient)->post('Slack', SLACK_URL, ['text' => NAN]);
        $this->fail('No exception thrown.');
    } catch (AlertFailed $e) {
        expect($e->getMessage())->toBe('Slack: the request could not be built; check the webhook URL or token.');
    }
});

it('keeps the service\'s explanation of a refusal, without the secrets', function (string $channel, string $url, string $body, string $message) {
    try {
        webhookClient(new FakeHttpClient(new Response(400, [], $body)))->post($channel, $url, []);
        $this->fail('No exception thrown.');
    } catch (AlertFailed $e) {
        expect($e->getMessage())->toBe($message)
            ->and($e->getMessage())->not->toContain('secret');
    }
})->with([
    'telegram' => ['Telegram', 'https://api.telegram.org/bot'.TELEGRAM_TOKEN.'/sendMessage', '{"ok":false,"error_code":400,"description":"Bad Request: chat not found"}', 'Telegram answered with HTTP 400: Bad Request: chat not found'],
    'telegram quoting the token' => ['Telegram', 'https://api.telegram.org/bot'.TELEGRAM_TOKEN.'/sendMessage', '{"description":"Unauthorized: bot'.TELEGRAM_TOKEN.' or secret-telegram_TOKEN"}', 'Telegram answered with HTTP 400: Unauthorized: [redacted]:[redacted] or [redacted]'],
    'discord' => ['Discord', DISCORD_URL, '{"message":"Cannot send an empty message\nat https://discord.com/api/webhooks/123/secret-discord","code":50006}', 'Discord answered with HTTP 400: Cannot send an empty message at [redacted]'],
    'slack plain text' => ['Slack', SLACK_URL, "invalid_payload\n", 'Slack answered with HTTP 400: invalid_payload'],
    'html error page' => ['Slack', SLACK_URL, "<html>\n<body>secret</body></html>", 'Slack answered with HTTP 400.'],
    'json without an explanation' => ['Discord', DISCORD_URL, '{"code":0}', 'Discord answered with HTTP 400.'],
    'long explanation' => ['Telegram', 'https://api.telegram.org/bot1:x/sendMessage', '{"description":"'.str_repeat('y', 300).'"}', 'Telegram answered with HTTP 400: '.str_repeat('y', AlertFailed::MAX_DETAIL - 1).'…'],
]);

it('keeps an explanation as it is when there is no URL to hide', function () {
    expect(AlertFailed::status('Custom', 503, 'down for maintenance')->getMessage())->toBe('Custom answered with HTTP 503: down for maintenance');
});

it('hides the secrets from var_dump and print_r', function () {
    $poster = webhookClient(new FakeHttpClient);
    $dump = print_r([
        new SlackWebhookSender($poster, SLACK_URL),
        new DiscordWebhookSender($poster, DISCORD_URL),
        new TelegramBotSender($poster, TELEGRAM_TOKEN, '-1001'),
    ], true);

    expect($dump)->not->toContain('secret')
        ->and($dump)->toContain('[redacted]')
        ->and($dump)->toContain('-1001');
});

it('refuses to be serialized, which would write the secret out', function (Closure $sender) {
    $built = $sender(webhookClient(new FakeHttpClient));

    expect(fn () => serialize($built))->toThrow(LogicException::class, 'A secret (a webhook URL, bot token or API token) is not serialized; build its owner again from the configuration.');
})->with([
    'slack' => [fn (WebhookPoster $poster) => new SlackWebhookSender($poster, SLACK_URL)],
    'discord' => [fn (WebhookPoster $poster) => new DiscordWebhookSender($poster, DISCORD_URL)],
    'telegram' => [fn (WebhookPoster $poster) => new TelegramBotSender($poster, TELEGRAM_TOKEN, '-1001')],
]);

it('keeps a secret out of print_r and serialize, and hands it over when asked', function () {
    $secret = new Secret(SLACK_URL);

    $dump = print_r($secret, true);

    expect($secret->reveal())->toBe(SLACK_URL)
        ->and($dump)->toContain('[redacted]')
        ->and($dump)->not->toContain('secret')
        ->and(fn () => serialize($secret))->toThrow(LogicException::class);
});
