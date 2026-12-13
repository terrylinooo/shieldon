<?php

declare(strict_types=1);

use Shieldon\Core\Captcha\FormOptions;
use Shieldon\Core\Captcha\HasStyles;
use Shieldon\Core\Captcha\SliderCaptcha;
use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Storage\InMemoryCounterStore;

const SLIDER_CAPTCHA_SECRET = 'a slider puzzle secret of 32 b..';

/** The form the browser script is tested against; see resources/panel/test/slider.test.ts. */
const SLIDER_FIXTURE = __DIR__.'/../../../resources/panel/test/fixtures/slider-form.html';

/** Where the fixture's gap is. */
const SLIDER_FIXTURE_X = 244;

beforeEach(function () {
    $this->clock = new FrozenClock(1_728_000_000);
    $this->counters = new InMemoryCounterStore($this->clock);
    $this->captcha = new SliderCaptcha(SLIDER_CAPTCHA_SECRET, $this->counters, $this->clock);
    $this->visitor = new Visitor('192.0.2.1');
});

function sliderToken(string $html): string
{
    preg_match('/name="shieldon_slider_token" value="([^"]*)"/', $html, $token);

    return $token[1] ?? '';
}

/**
 * Where the gap is, found the way only the server can: the x whose answer
 * MAC is the token's.
 */
function sliderAnswer(string $html, string $ip = '192.0.2.1', string $secret = SLIDER_CAPTCHA_SECRET): int
{
    [$nonce, $expires, , $mac] = explode('.', sliderToken($html));
    preg_match('/data-max="(\d+)"/', $html, $max);

    for ($x = 0; $x <= (int) $max[1]; $x++) {
        $expected = hash_hmac('sha256', implode("\n", ['shieldon-slider-captcha-v1', 'answer', $nonce, $expires, $ip, (string) $x]), $secret, true);

        if (rtrim(strtr(base64_encode($expected), '+/', '-_'), '=') === $mac) {
            return $x;
        }
    }

    throw new LogicException('The token has no answer.');
}

/**
 * A drag as a hand makes it: from 0 to $x over $duration milliseconds,
 * slowing down at the end, drifting a pixel or two.
 */
function sliderTrail(int $x, int $duration = 800, int $points = 20): string
{
    $trail = [];

    for ($i = 0; $i < $points; $i++) {
        $t = $i / ($points - 1);
        $trail[] = implode(',', [(int) round($t * ($duration - 50)), (int) round($x * (1 - (1 - $t) ** 2)), (int) round(sin($t * 3) * 2)]);
    }

    return implode(';', $trail);
}

/**
 * @return array<string, string>
 */
function sliderInput(string $html, ?int $x = null, ?string $duration = null, ?string $trail = null): array
{
    $x ??= sliderAnswer($html);

    return [
        SliderCaptcha::ANSWER => (string) $x,
        SliderCaptcha::DURATION => $duration ?? '800',
        SliderCaptcha::TRAIL => $trail ?? sliderTrail($x),
        SliderCaptcha::TOKEN => sliderToken($html),
    ];
}

function sliderTamper(string $token, int $part, string $value): string
{
    $parts = explode('.', $token);
    $parts[$part] = $value;

    return implode('.', $parts);
}

/**
 * @return list<string> The picture and the piece, decoded.
 */
function sliderImages(string $html): array
{
    preg_match_all('/src="data:image\/(?:png|jpeg);base64,([^"]+)"/', $html, $images);

    return array_map(fn (string $data): string => (string) base64_decode($data, true), $images[1]);
}

it('renders the puzzle, its controls and the answer fields', function () {
    $html = $this->captcha->form($this->visitor, new FormOptions(nonce: 'n0nce'));

    expect($html)->toStartWith('<div class="shieldon-slider-captcha" data-max="252" data-submit="auto" data-hint="Drag the slider, or move it with the arrow keys and press Enter')
        ->toContain('<img class="shieldon-slider-picture" src="data:image/png;base64,')
        ->toContain('alt="A picture with a piece cut out" width="320" height="160">')
        ->toContain('<img class="shieldon-slider-piece" src="data:image/png;base64,')
        ->toContain('alt="" width="68" height="160">')
        ->toContain('<button type="button" class="shieldon-slider-refresh" aria-label="Get a new puzzle" title="Get a new puzzle" hidden><svg viewBox="0 0 24 24"')
        ->toContain('<div class="shieldon-slider-track" dir="ltr" hidden><span class="shieldon-slider-label" dir="auto" aria-hidden="true">Drag to fit the piece</span>')
        ->toContain('<div class="shieldon-slider-rail"><div class="shieldon-slider-fill"></div>')
        ->toContain('role="slider" tabindex="0" aria-label="Position of the piece" aria-valuemin="0" aria-valuemax="252" aria-valuenow="0"')
        ->toContain('<p class="shieldon-slider-status" role="status" aria-live="polite">This check runs a script in your browser.')
        ->toContain('<input type="hidden" name="shieldon_slider" value=""><input type="hidden" name="shieldon_slider_duration" value="">')
        ->toMatch('/name="shieldon_slider_token" value="[a-f0-9]{32}\.1728000300\.[A-Za-z0-9_-]{43}\.[A-Za-z0-9_-]{43}"/')
        ->toContain('</div><script nonce="n0nce">(function (shieldonElement) {')
        // The script's leading comment is left out of the page.
        ->not->toContain('Shieldon slider CAPTCHA: the browser side');
});

it('waits for the visitor after a failed try, and uses the texts it is given, escaped', function () {
    $html = $this->captcha->form($this->visitor, new FormOptions(text: [
        'slider.hint' => '<b>拖動</b>',
        'slider.blocked' => '<script>',
        'slider.refresh' => '"換一張"',
        'slider.track' => '<i>拖</i>',
    ], retry: true));

    expect($html)->toContain('data-submit="manual" data-hint="&lt;b&gt;拖動&lt;/b&gt;"')
        ->toContain('aria-hidden="true">&lt;i&gt;拖&lt;/i&gt;</span>')
        ->toContain('aria-label="&quot;換一張&quot;"')
        ->toContain('aria-live="polite">&lt;script&gt;</p>');
});

it('renders what the browser script is tested against', function () {
    // The fixture is a form rendered by this class, with the script left
    // out. Comparing the markup around the random values keeps it, and so
    // the script's tests, in step with form().
    $shape = fn (string $html) => preg_replace(
        ['/<script>.*<\/script>/s', '/base64,[^"]+"/', '/value="[a-f0-9]{32}\.[^"]+"/'],
        ['<script></script>', 'base64,IMAGE"', 'value="TOKEN"'],
        $html,
    );

    $fixture = trim((string) file_get_contents(SLIDER_FIXTURE));

    expect($shape($fixture))->toBe($shape($this->captcha->form($this->visitor, new FormOptions)))
        ->and(sliderAnswer($fixture))->toBe(SLIDER_FIXTURE_X)
        ->and($this->captcha->verify($this->visitor, sliderInput($fixture, SLIDER_FIXTURE_X)))->toBeTrue();
});

it('accepts the gap\'s x, once', function () {
    $input = sliderInput($this->captcha->form($this->visitor, new FormOptions));

    expect($this->captcha->verify($this->visitor, $input))->toBeTrue()
        ->and($this->captcha->verify($this->visitor, $input))->toBeFalse();
});

it('accepts the piece up to the tolerance off, no further', function (int $off, bool $passes) {
    $html = $this->captcha->form($this->visitor, new FormOptions);

    expect($this->captcha->verify($this->visitor, sliderInput($html, sliderAnswer($html) + $off)))->toBe($passes);
})->with([
    'the tolerance short' => [-4, true],
    'the tolerance beyond' => [4, true],
    'a pixel more short' => [-5, false],
    'a pixel more beyond' => [5, false],
]);

it('takes a tolerance of its own', function () {
    $captcha = new SliderCaptcha(SLIDER_CAPTCHA_SECRET, $this->counters, $this->clock, tolerance: 1);
    $html = $captcha->form($this->visitor, new FormOptions);
    $again = $captcha->form($this->visitor, new FormOptions);

    expect($captcha->verify($this->visitor, sliderInput($html, sliderAnswer($html) + 1)))->toBeTrue()
        ->and($captcha->verify($this->visitor, sliderInput($again, sliderAnswer($again) + 2)))->toBeFalse();
});

it('spends the token on a wrong answer too', function () {
    $html = $this->captcha->form($this->visitor, new FormOptions);

    expect($this->captcha->verify($this->visitor, sliderInput($html, sliderAnswer($html) - 20)))->toBeFalse()
        ->and($this->captcha->verify($this->visitor, sliderInput($html)))->toBeFalse();
});

it('spends the token on a failed drag check too', function () {
    $html = $this->captcha->form($this->visitor, new FormOptions);

    expect($this->captcha->verify($this->visitor, sliderInput($html, duration: '10')))->toBeFalse()
        ->and($this->captcha->verify($this->visitor, sliderInput($html)))->toBeFalse();
});

it('refuses an answer after the token expires', function () {
    $input = sliderInput($this->captcha->form($this->visitor, new FormOptions));
    $this->clock->advance(300);

    expect($this->captcha->verify($this->visitor, $input))->toBeFalse();
});

it('allows a few seconds of clock skew between servers, no more', function (int $ahead, bool $passes) {
    // Issued by a server whose clock runs ahead of this one.
    $other = new SliderCaptcha(SLIDER_CAPTCHA_SECRET, $this->counters, new FrozenClock(1_728_000_000 + $ahead));

    expect($this->captcha->verify($this->visitor, sliderInput($other->form($this->visitor, new FormOptions))))->toBe($passes);
})->with([
    'the most skew allowed' => [SliderCaptcha::CLOCK_SKEW, true],
    'one second more' => [SliderCaptcha::CLOCK_SKEW + 1, false],
]);

it('refuses the token from another IP address, without spending it', function () {
    $html = $this->captcha->form($this->visitor, new FormOptions);

    expect($this->captcha->verify(new Visitor('192.0.2.2'), sliderInput($html)))->toBeFalse()
        ->and($this->captcha->verify($this->visitor, sliderInput($html)))->toBeTrue();
});

it('refuses a token that was altered, without spending it', function (int $part, string $value) {
    $html = $this->captcha->form($this->visitor, new FormOptions);
    $input = sliderInput($html);

    expect($this->captcha->verify($this->visitor, [...$input, SliderCaptcha::TOKEN => sliderTamper($input[SliderCaptcha::TOKEN], $part, $value)]))->toBeFalse()
        ->and($this->captcha->verify($this->visitor, $input))->toBeTrue();
})->with([
    'nonce' => [0, str_repeat('a', 32)],
    'expiry' => [1, '1728000299'],
    'token MAC' => [2, str_repeat('A', 43)],
    'answer MAC' => [3, str_repeat('A', 43)],
]);

it('refuses malformed or oversized answers before writing the store', function (Closure $change) {
    $html = $this->captcha->form($this->visitor, new FormOptions);
    $input = sliderInput($html);

    expect($this->captcha->verify($this->visitor, $change($input)))->toBeFalse()
        ->and($this->captcha->verify($this->visitor, $input))->toBeTrue();
})->with([
    'no answer' => [fn (array $input) => array_diff_key($input, [SliderCaptcha::ANSWER => true])],
    'no duration' => [fn (array $input) => array_diff_key($input, [SliderCaptcha::DURATION => true])],
    'no trail' => [fn (array $input) => array_diff_key($input, [SliderCaptcha::TRAIL => true])],
    'no token' => [fn (array $input) => array_diff_key($input, [SliderCaptcha::TOKEN => true])],
    'an array' => [fn (array $input) => [...$input, SliderCaptcha::ANSWER => [$input[SliderCaptcha::ANSWER]]]],
    'a fraction' => [fn (array $input) => [...$input, SliderCaptcha::ANSWER => $input[SliderCaptcha::ANSWER].'.0']],
    'a leading zero' => [fn (array $input) => [...$input, SliderCaptcha::ANSWER => '0'.$input[SliderCaptcha::ANSWER]]],
    'a sign' => [fn (array $input) => [...$input, SliderCaptcha::ANSWER => '+'.$input[SliderCaptcha::ANSWER]]],
    'a new line' => [fn (array $input) => [...$input, SliderCaptcha::ANSWER => $input[SliderCaptcha::ANSWER]."\n"]],
    'beyond the picture' => [fn (array $input) => [...$input, SliderCaptcha::ANSWER => '253']],
    'a negative duration' => [fn (array $input) => [...$input, SliderCaptcha::DURATION => '-800']],
    'a duration of eight digits' => [fn (array $input) => [...$input, SliderCaptcha::DURATION => '10000000']],
    'letters in the trail' => [fn (array $input) => [...$input, SliderCaptcha::TRAIL => 'a,b,c;'.$input[SliderCaptcha::TRAIL]]],
    'a trail that ends with a separator' => [fn (array $input) => [...$input, SliderCaptcha::TRAIL => $input[SliderCaptcha::TRAIL].';']],
    'a point of two values' => [fn (array $input) => [...$input, SliderCaptcha::TRAIL => '0,0;'.$input[SliderCaptcha::TRAIL]]],
    'a trail of 301 points' => [fn (array $input) => [...$input, SliderCaptcha::TRAIL => sliderTrail((int) $input[SliderCaptcha::ANSWER], 3000, 301)]],
    'a trail too long to match' => [fn (array $input) => [...$input, SliderCaptcha::TRAIL => str_repeat('1', 300 * 19 + 1)]],
    'a malformed token' => [fn (array $input) => [...$input, SliderCaptcha::TOKEN => $input[SliderCaptcha::TOKEN].'.']],
]);

it('takes the longest trail the script may send', function () {
    $html = $this->captcha->form($this->visitor, new FormOptions);
    $x = sliderAnswer($html);

    expect($this->captcha->verify($this->visitor, sliderInput($html, $x, '5000', sliderTrail($x, 5000, 300))))->toBeTrue();
});

it('checks how long the drag took', function (string $duration, bool $passes) {
    $html = $this->captcha->form($this->visitor, new FormOptions);
    $x = sliderAnswer($html);

    expect($this->captcha->verify($this->visitor, sliderInput($html, $x, $duration, sliderTrail($x, (int) $duration))))->toBe($passes);
})->with([
    'the shortest' => ['300', true],
    'a little too short' => ['299', false],
    'as long as the token lasts' => ['300000', true],
    'longer than the token' => ['300001', false],
]);

it('takes a minimum duration of its own, or none', function () {
    $captcha = new SliderCaptcha(SLIDER_CAPTCHA_SECRET, $this->counters, $this->clock, minDuration: 0);
    $html = $captcha->form($this->visitor, new FormOptions);
    $x = sliderAnswer($html);

    expect($captcha->verify($this->visitor, sliderInput($html, $x, '60', sliderTrail($x, 60, 5))))->toBeTrue();
});

it('checks the trail of a pointer drag', function (Closure $trail, bool $passes) {
    $html = $this->captcha->form($this->visitor, new FormOptions);
    $x = sliderAnswer($html);

    expect($this->captcha->verify($this->visitor, sliderInput($html, $x, '800', $trail($x))))->toBe($passes);
})->with([
    'five points' => [fn (int $x) => sliderTrail($x, 800, 5), true],
    'four points' => [fn (int $x) => sliderTrail($x, 800, 4), false],
    'time that goes back' => [fn (int $x) => '0,0,0;100,10,1;90,20,1;200,40,0;300,'.$x.',0', false],
    'points at the same time' => [fn (int $x) => '0,0,0;100,10,1;100,12,1;200,40,0;300,'.$x.',0', true],
    'all at the same time' => [fn (int $x) => '5,0,0;5,10,1;5,20,1;5,40,0;5,'.$x.',0', false],
    'longer than the duration' => [fn (int $x) => '0,0,0;100,10,1;200,20,1;300,40,0;801,'.$x.',0', false],
    'ending elsewhere' => [fn (int $x) => sliderTrail($x - 5), false],
    'ending within the tolerance' => [fn (int $x) => sliderTrail($x - 4), true],
    // Even steps that end within the tolerance of the answer.
    'a ruler-straight line at an even speed' => [fn (int $x) => implode(';', array_map(fn (int $i) => ($i * 100).','.($i * intdiv($x, 4)).',0', range(0, 4))), false],
    'a straight line at an uneven speed' => [fn (int $x) => '0,0,0;100,10,0;200,30,0;300,60,0;400,'.$x.',0', true],
    'an even speed that drifts' => [fn (int $x) => implode(';', array_map(fn (int $i) => ($i * 100).','.($i * intdiv($x, 4)).','.($i === 2 ? 1 : 0), range(0, 4))), true],
    'drift only at the start' => [fn (int $x) => implode(';', array_map(fn (int $i) => ($i * 100).','.($i * intdiv($x, 4)).','.($i === 0 ? -1 : 0), range(0, 4))), true],
]);

it('takes a keyboard answer without a trail, checking only the duration', function (string $duration, bool $passes) {
    $html = $this->captcha->form($this->visitor, new FormOptions);

    expect($this->captcha->verify($this->visitor, sliderInput($html, duration: $duration, trail: SliderCaptcha::KEYBOARD)))->toBe($passes);
})->with([
    'slow enough' => ['1500', true],
    'too fast' => ['120', false],
]);

it('draws a PNG picture and piece of the configured size', function () {
    $captcha = new SliderCaptcha(SLIDER_CAPTCHA_SECRET, $this->counters, $this->clock, width: 400, height: 200, pieceSize: 60);
    [$picture, $piece] = sliderImages($captcha->form($this->visitor, new FormOptions));
    $pictureInfo = getimagesizefromstring($picture);
    $pieceInfo = getimagesizefromstring($piece);

    expect($pictureInfo)->toMatchArray([0 => 400, 1 => 200, 'mime' => 'image/png'])
        // A side of 60, a tab of 12 and 4 pixels of padding on each side.
        ->and($pieceInfo)->toMatchArray([0 => 80, 1 => 200, 'mime' => 'image/png'])
        ->and(strlen($picture))->toBeLessThan(20_000);

    $image = imagecreatefromstring($piece);
    // The corners of the piece's column are transparent.
    expect(imagecolorat($image, 0, 0) >> 24)->toBe(127)
        ->and(imagecolorat($image, 79, 199) >> 24)->toBe(127);
});

it('keeps the gap clear of the start and the right edge, and the piece within the picture', function () {
    for ($i = 0; $i < 40; $i++) {
        $html = $this->captcha->form($this->visitor, new FormOptions);
        $x = sliderAnswer($html);
        $piece = imagecreatefromstring(sliderImages($html)[1]);
        $rows = array_filter(range(0, 159), function (int $row) use ($piece): bool {
            for ($column = 0; $column < 68; $column++) {
                if ((imagecolorat($piece, $column, $row) >> 24) < 127) {
                    return true;
                }
            }

            return false;
        });

        $edge = array_filter(range(0, 159), fn (int $row): bool => (imagecolorat($piece, 0, $row) >> 24) < 127);

        // 68 is the piece's column: the gap is beyond a piece's width from
        // the start and ends inside the picture.
        expect($x)->toBeGreaterThanOrEqual(78)->toBeLessThanOrEqual(320 - 68 - 4)
            ->and(min($rows))->toBeGreaterThanOrEqual(4)
            ->and(max($rows))->toBeLessThanOrEqual(160 - 4)
            ->and(max($rows) - min($rows))->toBeLessThan(68)
            // The outline stays inside the column, so nothing of it is cut
            // off at the picture's left edge where the piece starts.
            ->and($edge)->toBe([]);
    }
});

it('cuts the puzzle from a background file, cropped to cover the picture', function (int $width, int $height) {
    $file = tempnam(sys_get_temp_dir(), 'slider').'.png';
    $source = imagecreatetruecolor($width, $height);
    imagefilledrectangle($source, 0, 0, $width - 1, $height - 1, (int) imagecolorallocate($source, 200, 30, 30));
    imagepng($source, $file);

    try {
        $captcha = new SliderCaptcha(SLIDER_CAPTCHA_SECRET, $this->counters, $this->clock, backgrounds: [$file]);
        $html = $captcha->form($this->visitor, new FormOptions);
        $picture = imagecreatefromstring(sliderImages($html)[0]);
        $corner = imagecolorsforindex($picture, imagecolorat($picture, 319, 159));

        expect(imagesx($picture))->toBe(320)
            ->and(imagesy($picture))->toBe(160)
            // The file's red, give or take the 256-colour palette.
            ->and($corner['red'])->toBeGreaterThan(185)
            ->and($corner['green'])->toBeLessThan(45)
            ->and($captcha->verify($this->visitor, sliderInput($html)))->toBeTrue();
    } finally {
        unlink($file);
    }
})->with([
    'larger and wider' => [1200, 300],
    'smaller and taller' => [100, 300],
]);

it('refuses background files it cannot use', function (string $file) {
    new SliderCaptcha(SLIDER_CAPTCHA_SECRET, $this->counters, $this->clock, backgrounds: [$file]);
})->with([
    'missing' => ['/nonexistent/picture.png'],
    'a directory' => [__DIR__],
    'not a picture' => [__FILE__],
])->throws(InvalidArgumentException::class, 'must be a readable JPEG, PNG, GIF or WebP file that GD supports.');

it('names the background file it cannot use', function () {
    new SliderCaptcha(SLIDER_CAPTCHA_SECRET, $this->counters, $this->clock, backgrounds: ['/nonexistent/picture.png']);
})->throws(InvalidArgumentException::class, 'The slider CAPTCHA background "/nonexistent/picture.png" must be a readable JPEG, PNG, GIF or WebP file that GD supports.');

it('checks its options', function (array $options, string $message) {
    expect(fn () => new SliderCaptcha(...['secret' => SLIDER_CAPTCHA_SECRET, 'counters' => $this->counters, 'clock' => $this->clock, ...$options]))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'a short secret' => [['secret' => str_repeat('s', 15)], 'The slider CAPTCHA secret must be at least 16 bytes long.'],
    'too narrow' => [['width' => 199], 'The slider CAPTCHA must be 200 to 640 pixels wide and 100 to 400 high, 199x160 given.'],
    'too wide' => [['width' => 641], 'The slider CAPTCHA must be 200 to 640 pixels wide and 100 to 400 high, 641x160 given.'],
    'too low' => [['height' => 99], 'The slider CAPTCHA must be 200 to 640 pixels wide and 100 to 400 high, 320x99 given.'],
    'too high' => [['height' => 401], 'The slider CAPTCHA must be 200 to 640 pixels wide and 100 to 400 high, 320x401 given.'],
    'a small piece' => [['pieceSize' => 29], 'The slider CAPTCHA piece size must be between 30 and 80 pixels, 29 given.'],
    'a large piece' => [['pieceSize' => 81], 'The slider CAPTCHA piece size must be between 30 and 80 pixels, 81 given.'],
    'a piece too wide for the picture' => [['width' => 200, 'pieceSize' => 50], 'The slider CAPTCHA piece of 50 pixels needs a picture at least 224x76.'],
    'a piece too high for the picture' => [['height' => 100, 'pieceSize' => 80], 'The slider CAPTCHA piece of 80 pixels needs a picture at least 332x112.'],
    'blind guesses passing too often' => [['tolerance' => 6], 'The slider CAPTCHA would let a blind guess pass 7.6% of the time (a tolerance of 6 pixels over 171 positions); at most 6% is allowed: lower the tolerance, or widen the picture or shrink the piece.'],
    'a small picture with a large tolerance' => [['width' => 200, 'height' => 100, 'pieceSize' => 30, 'tolerance' => 10], 'The slider CAPTCHA would let a blind guess pass 21.2% of the time (a tolerance of 10 pixels over 99 positions); at most 6% is allowed: lower the tolerance, or widen the picture or shrink the piece.'],
    'a negative miss limit' => [['maxMisses' => -1], 'The slider CAPTCHA miss limit must be between 0 (off) and 100, -1 given.'],
    'too many misses allowed' => [['maxMisses' => 101], 'The slider CAPTCHA miss limit must be between 0 (off) and 100, 101 given.'],
    'a short miss window' => [['missWindow' => 59], 'The slider CAPTCHA miss window must be between 60 and 86400 seconds, 59 given.'],
    'a long miss window' => [['missWindow' => 86401], 'The slider CAPTCHA miss window must be between 60 and 86400 seconds, 86401 given.'],
    'an empty cache directory' => [['cacheDirectory' => ''], 'The slider CAPTCHA cache directory must be a path, or null for none.'],
    'no IPv6 prefix' => [['ipv6Prefix' => 0], 'The slider CAPTCHA IPv6 prefix must be between 1 and 128 bits, 0 given.'],
    'a long IPv6 prefix' => [['ipv6Prefix' => 129], 'The slider CAPTCHA IPv6 prefix must be between 1 and 128 bits, 129 given.'],
    'no tolerance' => [['tolerance' => 0], 'The slider CAPTCHA tolerance must be between 1 and 10 pixels, 0 given.'],
    'too much tolerance' => [['tolerance' => 11], 'The slider CAPTCHA tolerance must be between 1 and 10 pixels, 11 given.'],
    'no lifetime' => [['ttl' => 0], 'The slider CAPTCHA lifetime must be at least one second, 0 given.'],
    'a negative minimum duration' => [['minDuration' => -1], 'The slider CAPTCHA minimum duration must be between 0 and 5000 milliseconds and shorter than the lifetime, -1 given.'],
    'a long minimum duration' => [['minDuration' => 5001], 'The slider CAPTCHA minimum duration must be between 0 and 5000 milliseconds and shorter than the lifetime, 5001 given.'],
    'a minimum duration as long as the lifetime' => [['ttl' => 1, 'minDuration' => 1000], 'The slider CAPTCHA minimum duration must be between 0 and 5000 milliseconds and shorter than the lifetime, 1000 given.'],
]);

it('takes the smallest and largest sizes', function (int $width, int $height, int $pieceSize) {
    $captcha = new SliderCaptcha(SLIDER_CAPTCHA_SECRET, $this->counters, $this->clock, width: $width, height: $height, pieceSize: $pieceSize, tolerance: 2);
    $html = $captcha->form($this->visitor, new FormOptions);

    expect($captcha->verify($this->visitor, sliderInput($html)))->toBeTrue();
})->with([
    // The smallest needs a smaller tolerance to stay within MAX_BLIND_RATE.
    'smallest' => [200, 100, 30],
    'largest' => [640, 400, 80],
]);

it('ships its styles for the page\'s <head>', function () {
    expect($this->captcha)->toBeInstanceOf(HasStyles::class)
        ->and($this->captcha->styles())->toContain('.shieldon-slider-piece')
        ->toContain('prefers-reduced-motion')
        ->toContain('touch-action: none')
        ->not->toContain('</style');
});

/**
 * A picture of one colour in a temporary file.
 */
function sliderBackground(int $width, int $height, int $rgb = 0xC81E1E): string
{
    $file = tempnam(sys_get_temp_dir(), 'slider').'.png';
    $image = imagecreatetruecolor($width, $height);
    imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, $rgb);
    imagepng($image, $file);

    return $file;
}

/**
 * The pixels of the picture that differ from its colour at (0, 0): the gap
 * and the decoy, cut into a picture of one colour.
 *
 * @return list<array{int, int, int, int}> Red, green, blue and the pixel's x.
 */
function sliderChanged(string $picture): array
{
    $image = imagecreatefromstring($picture);
    $base = imagecolorsforindex($image, imagecolorat($image, 0, 0));
    $changed = [];

    for ($y = 0; $y < imagesy($image); $y++) {
        for ($x = 0; $x < imagesx($image); $x++) {
            $color = imagecolorsforindex($image, imagecolorat($image, $x, $y));

            if (abs($color['red'] - $base['red']) + abs($color['green'] - $base['green']) + abs($color['blue'] - $base['blue']) > 12) {
                $changed[] = [$color['red'], $color['green'], $color['blue'], $x];
            }
        }
    }

    return $changed;
}

it('cuts a fainter decoy of another shape right of the gap, never left of it', function () {
    $file = sliderBackground(320, 160);
    // At the defaults the gap is at 78 to 248 and its column is 68 wide:
    // a gap up to 176 leaves room for a decoy on its right.
    $seen = ['decoy' => 0, 'none' => 0];

    try {
        $captcha = new SliderCaptcha(SLIDER_CAPTCHA_SECRET, $this->counters, $this->clock, backgrounds: [$file]);

        for ($render = 0; $render < 60 && min($seen) < 2; $render++) {
            $html = $captcha->form($this->visitor, new FormOptions);
            $x = sliderAnswer($html);
            $columns = array_column(sliderChanged(sliderImages($html)[0]), 3);
            // The shapes sit 4 pixels inside their columns; the margins
            // absorb the fringe JPEG adds where GD has it (blocks of up
            // to 16 pixels with its colour subsampling).
            $right = count(array_filter($columns, fn (int $column): bool => $column >= $x + 68 + 16));

            // Nothing left of the gap's column; right of it, the decoy
            // whenever it fits (it covers about 2,700 pixels, a few
            // hundred less for its faint edges).
            expect(min($columns))->toBeGreaterThanOrEqual($x - 16);

            if ($x <= 176) {
                expect($right)->toBeGreaterThan(1_500);
                $seen['decoy']++;
            } else {
                expect($right)->toBe(0);
                $seen['none']++;
            }
        }
    } finally {
        unlink($file);
    }

    expect(min($seen))->toBeGreaterThanOrEqual(2);
});

it('shades the gap differently on every render', function () {
    $file = sliderBackground(320, 160);
    $average = function (string $picture): array {
        $changed = sliderChanged($picture);

        return array_map(fn (int $channel): float => array_sum(array_column($changed, $channel)) / count($changed), [0, 1, 2]);
    };

    try {
        $captcha = new SliderCaptcha(SLIDER_CAPTCHA_SECRET, $this->counters, $this->clock, width: 224, tolerance: 1, backgrounds: [$file]);
        $looks = array_map(fn () => $average(sliderImages($captcha->form($this->visitor, new FormOptions))[0]), range(1, 4));
    } finally {
        unlink($file);
    }

    // Four renders of the same picture: never twice the same mean colour.
    expect(count(array_unique(array_map(fn (array $look): string => sprintf('%.1f,%.1f,%.1f', ...$look), $looks))))->toBe(4);
});

it('sends a photo of the site\'s as JPEG', function () {
    $file = sliderBackground(640, 320);

    try {
        $html = (new SliderCaptcha(SLIDER_CAPTCHA_SECRET, $this->counters, $this->clock, backgrounds: [$file]))->form($this->visitor, new FormOptions);
    } finally {
        unlink($file);
    }

    expect($html)->toContain('<img class="shieldon-slider-picture" src="data:image/jpeg;base64,')
        ->and(getimagesizefromstring(sliderImages($html)[0]))->toMatchArray([0 => 320, 1 => 160, 'mime' => 'image/jpeg']);
})->skip((imagetypes() & IMG_JPG) === 0, 'GD here has no JPEG support; the PNG fallback is tested instead.');

it('sends a photo as PNG when GD has no JPEG, and a drawn picture always', function () {
    $file = sliderBackground(640, 320);

    try {
        $photo = (new SliderCaptcha(SLIDER_CAPTCHA_SECRET, $this->counters, $this->clock, backgrounds: [$file]))->form($this->visitor, new FormOptions);
    } finally {
        unlink($file);
    }

    expect($photo)->toContain('src="data:image/png;base64,')
        ->and($this->captcha->form($this->visitor, new FormOptions))->toContain('<img class="shieldon-slider-picture" src="data:image/png;base64,');
})->skip((imagetypes() & IMG_JPG) !== 0, 'GD here has JPEG; the JPEG path is tested instead.');

/**
 * Renders the puzzle in another PHP process, as the next request of
 * PHP-FPM would, where nothing is kept from this one.
 */
function sliderOtherProcess(string $file, string $directory): string
{
    $script = tempnam(sys_get_temp_dir(), 'slider').'.php';
    file_put_contents($script, sprintf(<<<'PHP'
        <?php
        require %s;
        $clock = new Shieldon\Core\Clock\FrozenClock(1_728_000_000);
        $captcha = new Shieldon\Core\Captcha\SliderCaptcha(%s, new Shieldon\Core\Storage\InMemoryCounterStore($clock), $clock, backgrounds: [%s], cacheDirectory: %s);
        echo $captcha->form(new Shieldon\Core\Inspection\Visitor('192.0.2.1'), new Shieldon\Core\Captcha\FormOptions);
        PHP, var_export(dirname(__DIR__, 3).'/vendor/autoload.php', true), var_export(SLIDER_CAPTCHA_SECRET, true), var_export($file, true), var_export($directory, true)));

    try {
        exec(escapeshellarg(PHP_BINARY).' -d pcov.enabled=0 '.escapeshellarg($script), $output, $status);
    } finally {
        unlink($script);
    }

    expect($status)->toBe(0);

    return implode("\n", $output);
}

/**
 * Whether a rendered picture's corner is more blue than red.
 */
function sliderBlue(string $html): bool
{
    $image = imagecreatefromstring(sliderImages($html)[0]);
    $color = imagecolorsforindex($image, imagecolorat($image, 2, 2));

    return $color['blue'] > $color['red'];
}

/**
 * A fresh directory for scaled copies.
 */
function sliderCacheDirectory(): string
{
    $directory = sys_get_temp_dir().'/shieldon-slider-test-'.bin2hex(random_bytes(4));
    mkdir($directory, 0700);

    return $directory;
}

function sliderRemove(string $directory): void
{
    array_map(unlink(...), glob($directory.'/*') ?: []);
    rmdir($directory);
}

it('keeps no scaled copy on disk without a cache directory', function () {
    $file = sliderBackground(2000, 1000);
    $before = glob(sys_get_temp_dir().'/shieldon-slider-*.png') ?: [];

    try {
        $captcha = new SliderCaptcha(SLIDER_CAPTCHA_SECRET, $this->counters, $this->clock, backgrounds: [$file]);
        $html = $captcha->form($this->visitor, new FormOptions);
    } finally {
        unlink($file);
    }

    expect(glob(sys_get_temp_dir().'/shieldon-slider-*.png') ?: [])->toBe($before)
        ->and(getimagesizefromstring(sliderImages($html)[0]))->toMatchArray([0 => 320, 1 => 160]);
});

it('keeps a large background\'s scaled copy in the cache directory, for the user alone and for other processes', function () {
    $file = sliderBackground(2000, 1000);
    $directory = sliderCacheDirectory();

    try {
        $captcha = new SliderCaptcha(SLIDER_CAPTCHA_SECRET, $this->counters, $this->clock, backgrounds: [$file], cacheDirectory: $directory.'/');
        $html = $captcha->form($this->visitor, new FormOptions);
        $copies = glob($directory.'/*') ?: [];

        // Twice the picture's size covers 2000×1000 at 640×320.
        expect($copies)->toHaveCount(1)
            ->and(basename($copies[0]))->toMatch('/^shieldon-slider-[a-f0-9]{24}-[a-f0-9]{16}\.png\z/')
            ->and(getimagesize($copies[0]))->toMatchArray([0 => 640, 1 => 320])
            ->and(fileperms($copies[0]) & 0777)->toBe(0600)
            ->and($captcha->verify($this->visitor, sliderInput($html)))->toBeTrue();

        // Another process takes the copy rather than the file: a blue
        // copy shows through a red picture.
        $blue = imagecreatetruecolor(640, 320);
        imagefilledrectangle($blue, 0, 0, 639, 319, 0x1E1EC8);
        imagepng($blue, $copies[0]);

        expect(sliderBlue(sliderOtherProcess($file, $directory)))->toBeTrue();
    } finally {
        unlink($file);
        sliderRemove($directory);
    }
});

it('ignores a copy that is not the size of a scaled copy, and writes it again', function (int $width, int $height) {
    $file = sliderBackground(2000, 1000);
    $directory = sliderCacheDirectory();

    try {
        (new SliderCaptcha(SLIDER_CAPTCHA_SECRET, $this->counters, $this->clock, backgrounds: [$file], cacheDirectory: $directory))
            ->form($this->visitor, new FormOptions);
        [$copy] = glob($directory.'/*') ?: [];
        $blue = imagecreatetruecolor($width, $height);
        imagefilledrectangle($blue, 0, 0, $width - 1, $height - 1, 0x1E1EC8);
        imagepng($blue, $copy);

        expect(sliderBlue(sliderOtherProcess($file, $directory)))->toBeFalse()
            ->and(getimagesize($copy))->toMatchArray([0 => 640, 1 => 320]);
    } finally {
        unlink($file);
        sliderRemove($directory);
    }
})->with([
    'larger' => [4000, 2000],
    'a pixel off' => [641, 320],
]);

it('ignores a copy another user owns', function () {
    $file = sliderBackground(2000, 1000);
    $directory = sliderCacheDirectory();

    try {
        (new SliderCaptcha(SLIDER_CAPTCHA_SECRET, $this->counters, $this->clock, backgrounds: [$file], cacheDirectory: $directory))
            ->form($this->visitor, new FormOptions);
        [$copy] = glob($directory.'/*') ?: [];
        $blue = imagecreatetruecolor(640, 320);
        imagefilledrectangle($blue, 0, 0, 639, 319, 0x1E1EC8);
        imagepng($blue, $copy);
        chown($copy, 65534);

        expect(sliderBlue(sliderOtherProcess($file, $directory)))->toBeFalse()
            ->and(fileowner($copy))->toBe(0);
    } finally {
        unlink($file);
        sliderRemove($directory);
    }
})->skip(! function_exists('posix_geteuid') || posix_geteuid() !== 0, 'Giving a file to another user takes root.');

it('makes a missing cache directory as a file cache would, and replaces the copy for another size, in a directory glob() would misread', function () {
    $file = sliderBackground(2000, 1000);
    $parent = sliderCacheDirectory();
    // "[x]" is a pattern to glob(): it would match "x", not itself.
    $directory = $parent.'/[x]/slider';
    $umask = umask(0022);

    try {
        (new SliderCaptcha(SLIDER_CAPTCHA_SECRET, $this->counters, $this->clock, backgrounds: [$file], cacheDirectory: $directory))
            ->form($this->visitor, new FormOptions);
        $first = scandir($directory);
        // The same file for a wider puzzle.
        (new SliderCaptcha(SLIDER_CAPTCHA_SECRET, $this->counters, $this->clock, width: 400, backgrounds: [$file], cacheDirectory: $directory))
            ->form($this->visitor, new FormOptions);
        $second = scandir($directory);
        $mode = fileperms($directory) & 0777;
    } finally {
        umask($umask);
        unlink($file);
        array_map(unlink(...), array_map(fn (string $name): string => $directory.'/'.$name, array_diff(scandir($directory) ?: [], ['.', '..'])));
        rmdir($directory);
        rmdir(dirname($directory));
        rmdir($parent);
    }

    // The default mode less the umask, as Laravel makes its cache's.
    expect($mode)->toBe(0755)
        ->and(array_values(array_diff($first, ['.', '..'])))->toHaveCount(1)
        ->and($kept = array_values(array_diff($second, ['.', '..'])))->toHaveCount(1)
        ->and($kept)->not->toBe(array_values(array_diff($first, ['.', '..'])));
});

it('replaces the copy of a background\'s older version', function () {
    $file = sliderBackground(2000, 1000);
    $directory = sliderCacheDirectory();

    try {
        $captcha = new SliderCaptcha(SLIDER_CAPTCHA_SECRET, $this->counters, $this->clock, backgrounds: [$file], cacheDirectory: $directory);
        $captcha->form($this->visitor, new FormOptions);
        $old = glob($directory.'/*') ?: [];

        // A new version of the picture, of another colour.
        $blue = imagecreatetruecolor(2000, 1000);
        imagefilledrectangle($blue, 0, 0, 1999, 999, 0x1E1EC8);
        imagepng($blue, $file);
        touch($file, time() + 10);
        clearstatcache();

        $html = $captcha->form($this->visitor, new FormOptions);
        $new = glob($directory.'/*') ?: [];
    } finally {
        unlink($file);
        sliderRemove($directory);
    }

    expect(sliderBlue($html))->toBeTrue()
        ->and($new)->toHaveCount(1)
        ->and($new)->not->toBe($old)
        // The file's half of the name stays; its version's changes.
        ->and(substr(basename($new[0]), 0, 41))->toBe(substr(basename($old[0]), 0, 41));
});

it('refuses a background too large to decode, from its header alone', function () {
    // A PNG header that says 4,001 × 3,000 pixels, with no picture after it.
    $header = pack('NNCCCCC', 4001, 3000, 8, 2, 0, 0, 0);
    $file = tempnam(sys_get_temp_dir(), 'slider').'.png';
    file_put_contents($file, "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.$header.pack('N', crc32('IHDR'.$header)));

    try {
        expect(fn () => new SliderCaptcha(SLIDER_CAPTCHA_SECRET, $this->counters, $this->clock, backgrounds: [$file]))
            ->toThrow(InvalidArgumentException::class, 'is 4001x3000 pixels; at most 12 megapixels are taken');
    } finally {
        unlink($file);
    }
});

it('locks a client out after three misses until the window has passed', function () {
    // Issued before the misses, answered right after them.
    $early = $this->captcha->form($this->visitor, new FormOptions);

    for ($i = 0; $i < 3; $i++) {
        $html = $this->captcha->form($this->visitor, new FormOptions);
        expect($this->captcha->verify($this->visitor, sliderInput($html, sliderAnswer($html) - 20)))->toBeFalse();
    }

    expect($this->captcha->verify($this->visitor, sliderInput($early)))->toBeFalse()
        ->and($this->captcha->form($this->visitor, new FormOptions(text: ['slider.locked' => '<請稍候>'])))
        ->toBe('<div class="shieldon-slider-captcha" data-locked="true"><p class="shieldon-slider-status" role="status" aria-live="polite">&lt;請稍候&gt;</p></div>')
        ->and($this->captcha->form($this->visitor, new FormOptions))->toContain('Too many wrong tries.')
        // Other clients are not locked out.
        ->and($this->captcha->form(new Visitor('192.0.2.2'), new FormOptions))->toContain('shieldon_slider_token');

    $this->clock->advance(600);
    $html = $this->captcha->form($this->visitor, new FormOptions);

    expect($this->captcha->verify($this->visitor, sliderInput($html)))->toBeTrue();
});

it('says how long to wait at most, in minutes rounded up from the window', function (int $window, string $minutes) {
    $captcha = new SliderCaptcha(SLIDER_CAPTCHA_SECRET, $this->counters, $this->clock, maxMisses: 1, missWindow: $window);
    $html = $captcha->form($this->visitor, new FormOptions);
    $captcha->verify($this->visitor, sliderInput($html, sliderAnswer($html) - 20));

    expect($captcha->form($this->visitor, new FormOptions))->toContain('Too many wrong tries. Please wait up to '.$minutes.' min, then reload the page.')
        ->and($captcha->form($this->visitor, new FormOptions(text: ['slider.locked' => '請等候最多 :minutes 分鐘。'])))->toContain('請等候最多 '.$minutes.' 分鐘。');
})->with([
    'one minute' => [60, '1'],
    'a part of a minute more' => [61, '2'],
    'the default' => [600, '10'],
]);

it('turns the miss limit off at 0, leaving the store alone', function () {
    $captcha = new SliderCaptcha(SLIDER_CAPTCHA_SECRET, $this->counters, $this->clock, maxMisses: 0);

    for ($i = 0; $i < 20; $i++) {
        $html = $captcha->form($this->visitor, new FormOptions);
        expect($captcha->verify($this->visitor, sliderInput($html, sliderAnswer($html) - 20)))->toBeFalse();
    }

    $html = $captcha->form($this->visitor, new FormOptions);

    expect($html)->toContain('shieldon_slider_token')
        ->and($this->counters->get('shieldon:captcha:slider:misses:192.0.2.1'))->toBe(0)
        ->and($captcha->verify($this->visitor, sliderInput($html)))->toBeTrue();
});

it('counts answers posted at once as they arrive, not after their verdicts', function () {
    // A store that hands over to the next request after each call, as
    // concurrent requests interleave: every request makes its first call
    // before any makes its second.
    $store = new class($this->counters) implements CounterStore
    {
        public function __construct(private CounterStore $inner) {}

        public function increment(string $key, int $ttl): int
        {
            return $this->pause($this->inner->increment($key, $ttl));
        }

        public function get(string $key): int
        {
            return $this->pause($this->inner->get($key));
        }

        public function forget(string $key): void
        {
            $this->inner->forget($key);
            $this->pause(0);
        }

        public function touch(string $pool, string $member, int $ttl): int
        {
            return $this->inner->touch($pool, $member, $ttl);
        }

        public function forgetPool(string $pool): void
        {
            $this->inner->forgetPool($pool);
        }

        private function pause(int $value): int
        {
            if (Fiber::getCurrent() !== null) {
                Fiber::suspend();
            }

            return $value;
        }
    };
    $captcha = new SliderCaptcha(SLIDER_CAPTCHA_SECRET, $store, $this->clock);
    // A script fetches ten puzzles, then posts ten answers at once; all
    // ten are right, to show how many are looked at.
    $inputs = array_map(fn (): array => sliderInput($captcha->form($this->visitor, new FormOptions)), range(1, 10));
    $requests = array_map(fn (array $input): Fiber => new Fiber(fn (): bool => $captcha->verify($this->visitor, $input)), $inputs);

    array_map(fn (Fiber $request) => $request->start(), $requests);

    while (array_filter($requests, fn (Fiber $request): bool => ! $request->isTerminated()) !== []) {
        foreach ($requests as $request) {
            if (! $request->isTerminated()) {
                $request->resume();
            }
        }
    }

    // Three tries were reserved before any verdict; the other seven were
    // refused unseen.
    expect(array_sum(array_map(fn (Fiber $request): int => (int) $request->getReturn(), $requests)))->toBe(3);
});

it('does not count a spent token sent again, as a reload of the failed page sends it', function () {
    $html = $this->captcha->form($this->visitor, new FormOptions);
    $input = sliderInput($html, sliderAnswer($html) - 20);

    for ($i = 0; $i < 5; $i++) {
        expect($this->captcha->verify($this->visitor, $input))->toBeFalse();
    }

    // One miss, the first post's; not five, which would lock the visitor out.
    expect($this->counters->get('shieldon:captcha:slider:misses:192.0.2.1'))->toBe(1)
        ->and($this->captcha->form($this->visitor, new FormOptions))->toContain('shieldon_slider_token');
});

it('counts a failed drag check as a miss, and a pass clears the count', function () {
    $miss = function (): void {
        $html = $this->captcha->form($this->visitor, new FormOptions);
        $this->captcha->verify($this->visitor, sliderInput($html, duration: '10'));
    };

    $miss();
    $miss();
    $html = $this->captcha->form($this->visitor, new FormOptions);
    expect($this->captcha->verify($this->visitor, sliderInput($html)))->toBeTrue();

    $miss();
    $miss();
    $html = $this->captcha->form($this->visitor, new FormOptions);
    expect($this->captcha->verify($this->visitor, sliderInput($html)))->toBeTrue();
});

it('counts only answers with an authentic token, so nobody can lock out another address', function () {
    for ($i = 0; $i < 10; $i++) {
        $html = $this->captcha->form($this->visitor, new FormOptions);
        $input = sliderInput($html, sliderAnswer($html) - 20);
        $this->captcha->verify($this->visitor, [...$input, SliderCaptcha::TOKEN => sliderTamper($input[SliderCaptcha::TOKEN], 3, str_repeat('A', 43))]);
        // Another address sending this visitor's tokens.
        $this->captcha->verify(new Visitor('192.0.2.99'), $input);
    }

    $html = $this->captcha->form($this->visitor, new FormOptions);

    expect($this->captcha->verify($this->visitor, sliderInput($html)))->toBeTrue();
});

it('counts an IPv6 network as one client, by the prefix it is given', function () {
    $captcha = new SliderCaptcha(SLIDER_CAPTCHA_SECRET, $this->counters, $this->clock, maxMisses: 2, missWindow: 60, ipv6Prefix: 64);
    $miss = function (string $ip) use ($captcha): void {
        $html = $captcha->form(new Visitor($ip), new FormOptions);
        $captcha->verify(new Visitor($ip), sliderInput($html, sliderAnswer($html, $ip) - 20, null, null));
    };

    $miss('2001:db8::1');
    $miss('2001:db8::2');

    expect($captcha->form(new Visitor('2001:db8::3'), new FormOptions))->toContain('data-locked="true"')
        ->and($captcha->form(new Visitor('2001:db8:0:1::1'), new FormOptions))->toContain('shieldon_slider_token');

    $this->clock->advance(60);

    expect($captcha->form(new Visitor('2001:db8::3'), new FormOptions))->toContain('shieldon_slider_token');
});
