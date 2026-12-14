<?php

declare(strict_types=1);

namespace Shieldon\Core\Captcha;

use GdImage;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Net\IpAddress;

/**
 * A slider puzzle drawn with GD: the visitor drags a jigsaw piece into the
 * gap cut out of a picture, or moves it with the arrow keys. No third
 * party, no session, no typing. Its upside is usability on touch screens,
 * nothing more.
 *
 * What it does not stop. A script that never looks at the picture and
 * posts any x within reach passes (2 × tolerance + 1) / positions of its
 * tries, about 5% at the defaults; the constructor refuses settings above
 * MAX_BLIND_RATE, and the miss limit below caps the tries. A script that
 * looks finds the gap: the shading of the gap changes with every render,
 * which defeats a fixed-multiple comparison, but normalized template
 * matching (one OpenCV call), edge detection or a vision model still
 * find it. A decoy gap may be cut to its right, always fainter: it is
 * there for people, to make them look at the shape, and adds nothing
 * against machines, since the darkest gap or the leftmost one is still
 * the real one. The drag checks are made by the visitor's browser, so
 * a bot can send any duration and trail it likes; they raise the cost of a script,
 * nothing more. What holds a scripted client back is the challenge
 * route's throttle and the miss limit.
 *
 * The miss limit: answers are counted per client (an IPv4 address or an
 * IPv6 network of $ipv6Prefix bits, as the filters count) in the
 * CounterStore. Each answer with an authentic token reserves one try
 * with an atomic increment before it is checked, so answers posted at
 * once count as they arrive, not after their verdicts; a pass clears
 * the count, a miss keeps its try. Once a client has used $maxMisses
 * tries within $missWindow seconds of its first, verify() refuses
 * without looking and form() says how long to wait. A forged token is
 * refused before the count, so nobody can lock out another address.
 * A $maxMisses of 0 turns the limit off, and a blind script passes its
 * plain (2 × tolerance + 1) / positions of every try.
 *
 * Who the limit locks out: everyone challenged behind the same address.
 * A carrier's NAT (CGNAT), an office or a school /64 is one client
 * here; one person there who misses $maxMisses times makes every
 * challenged visitor there wait up to $missWindow seconds. Raise
 * $maxMisses, shorten $missWindow, set $maxMisses to 0, or choose
 * another driver for a site with many visitors behind shared addresses.
 *
 * The answer stays on the server's side without server-side state. The
 * token is nonce.expires.tokenmac.answermac: the answer HMAC covers the
 * nonce, expiry, visitor's IP and the gap's x, and the token HMAC covers
 * all of those but x, the answer HMAC included, so a forged or altered
 * token is refused before the store is written, as is a malformed answer.
 * The first answer posted with a token spends it in the CounterStore,
 * right or wrong; then the answer HMAC is recomputed for each x within
 * the tolerance of the posted one (at most 2 × tolerance + 1 HMACs), so
 * x cannot be found offline without the secret. A token dated up to
 * CLOCK_SKEW seconds beyond the lifetime passes, for servers whose clocks
 * differ a little.
 *
 * The behaviour checks, lenient so as not to turn people away: the drag
 * lasted at least $minDuration milliseconds and no longer than the
 * token; a pointer drag has a trail of at least MIN_TRAIL_POINTS points
 * with times that never go back, ends where the answer says, and is not
 * a perfectly straight line at a perfectly even speed. Keyboard users
 * (arrow keys) leave no trail: their answer says "keyboard" and only the
 * duration is checked. A bot can claim to be a keyboard user too.
 *
 * Every form() call draws two images with GD, inlined as data: URIs: the
 * picture (a 256-colour PNG when drawn, a JPEG when cut from a photo of
 * the site's and GD has JPEG) and the piece, a PNG with alpha. The
 * browser script (scripts/slider.js) is inlined with the page's CSP
 * nonce; the styles come from styles() (HasStyles), for the page's
 * <head>. A person who cannot drag a pointer can use the arrow keys; a
 * person who cannot see the picture cannot solve it: offer them the
 * contact link of the challenge page, or another driver.
 */
final readonly class SliderCaptcha implements CaptchaInterface, HasStyles
{
    public const ANSWER = 'shieldon_slider';

    public const TOKEN = 'shieldon_slider_token';

    public const DURATION = 'shieldon_slider_duration';

    public const TRAIL = 'shieldon_slider_trail';

    /** The trail of an answer given with the keyboard. */
    public const KEYBOARD = 'keyboard';

    /** Seconds a token may be dated beyond the lifetime, for servers whose clocks differ. */
    public const CLOCK_SKEW = 5;

    /** The fewest points a pointer trail may have. The script records one every 16 ms or so. */
    public const MIN_TRAIL_POINTS = 5;

    /** The most points a trail may have; the script keeps fewer. */
    public const MAX_TRAIL_POINTS = 300;

    /**
     * The largest share of blind guesses the settings may let through:
     * (2 × tolerance + 1) / positions. The defaults give 5.3%; 6% leaves
     * them a little room, and with three tries per window a blind script
     * passes at most about one window in six.
     */
    public const MAX_BLIND_RATE = 0.06;

    /**
     * The largest background picture taken, in pixels. GD needs about
     * 7 bytes a pixel to decode one (a 12 MP PNG took 89 MB), so a larger
     * photo may not fit PHP's default memory_limit of 128 MB.
     */
    public const MAX_BACKGROUND_PIXELS = 12_000_000;

    private const SCRIPT = __DIR__.'/scripts/slider.js';

    private const STYLESHEET = __DIR__.'/styles/slider.css';

    private const TOKEN_PATTERN = '/^([a-f0-9]{32})\.(\d{1,12})\.([A-Za-z0-9_-]{43})\.([A-Za-z0-9_-]{43})\z/';

    /** "t,x,y" points (milliseconds since the start, the piece's x, the pointer's vertical drift), ";" between them. */
    private const TRAIL_PATTERN = '/^\d{1,7},\d{1,4},-?\d{1,4}(?:;\d{1,7},\d{1,4},-?\d{1,4}){0,299}\z/';

    /** The longest trail the pattern can match: 300 points of at most 7 + 4 + 5 digits and signs, and separators. */
    private const MAX_TRAIL_LENGTH = 300 * 19;

    /** Blank pixels around the piece, wide enough for its outline, which would be cut off at the picture's left edge otherwise. */
    private const PADDING = 4;

    /** A refresh arrow, drawn here rather than taken from a font, where the glyph varies. */
    private const REFRESH_ICON = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false">'
        .'<path d="M20 12a8 8 0 1 1-2.34-5.66M20 4v5h-5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';

    private string $secret;

    /** The piece's tab radius. */
    private int $tab;

    /** The width (and height) of the piece's image column. */
    private int $span;

    /** @var list<string> */
    private array $backgrounds;

    /**
     * @param  string  $secret  At least 16 bytes, kept on the server; the Laravel layer derives it from APP_KEY.
     * @param  int  $width  The picture's width in pixels, 200 to 640.
     * @param  int  $height  The picture's height in pixels, 100 to 400.
     * @param  int  $pieceSize  The side of the piece's square body, 30 to 80 pixels; its tabs add a fifth.
     * @param  int  $tolerance  How many pixels the piece may be off, 1 to 10, within MAX_BLIND_RATE.
     * @param  int  $ttl  Seconds a visitor has to solve it.
     * @param  int  $minDuration  The shortest drag accepted, in milliseconds, 0 to 5000.
     * @param  list<string>  $backgrounds  Pictures to cut the puzzle from (JPEG, PNG, GIF or WebP files of at most MAX_BACKGROUND_PIXELS), cropped to fit; none draws one.
     * @param  int  $maxMisses  Wrong answers a client may give within $missWindow, 1 to 100; 0 turns the limit off.
     * @param  int  $missWindow  Seconds from a client's first try until its count starts over, 60 to 86400.
     * @param  int  $ipv6Prefix  The bits of an IPv6 address that make one client, 1 to 128, as for the filters.
     * @param  string|null  $cacheDirectory  A directory the site's user can write, made when missing, to keep each background's scaled copy in across processes; null keeps it for the process only.
     *
     * @throws InvalidArgumentException when an option is out of range or a picture cannot be used.
     * @throws RuntimeException when the GD extension, or its PNG support, is missing.
     */
    public function __construct(
        #[\SensitiveParameter] string $secret,
        private CounterStore $counters,
        private Clock $clock,
        private int $width = 320,
        private int $height = 160,
        private int $pieceSize = 50,
        private int $tolerance = 4,
        private int $ttl = 300,
        private int $minDuration = 300,
        array $backgrounds = [],
        private int $maxMisses = 3,
        private int $missWindow = 600,
        private int $ipv6Prefix = 64,
        private ?string $cacheDirectory = null,
    ) {
        if (! extension_loaded('gd') || (imagetypes() & IMG_PNG) === 0) {
            // @codeCoverageIgnoreStart
            // The test images have GD with PNG, and an extension cannot be
            // unloaded from a running process.
            throw new RuntimeException('The slider CAPTCHA needs the GD extension with PNG support.');
            // @codeCoverageIgnoreEnd
        }

        if (strlen($secret) < 16) {
            throw new InvalidArgumentException('The slider CAPTCHA secret must be at least 16 bytes long.');
        }

        if ($width < 200 || $width > 640 || $height < 100 || $height > 400) {
            throw new InvalidArgumentException(sprintf('The slider CAPTCHA must be 200 to 640 pixels wide and 100 to 400 high, %dx%d given.', $width, $height));
        }

        if ($pieceSize < 30 || $pieceSize > 80) {
            throw new InvalidArgumentException(sprintf('The slider CAPTCHA piece size must be between 30 and 80 pixels, %d given.', $pieceSize));
        }

        $this->tab = intdiv($pieceSize, 5);
        $this->span = $pieceSize + $this->tab + 2 * self::PADDING;

        // Room for the piece at the start, a gap clear of it and of the
        // right edge, and a gap that fits the height.
        if ($width < 3 * $this->span + 20 || $height < $this->span + 8) {
            throw new InvalidArgumentException(sprintf(
                'The slider CAPTCHA piece of %d pixels needs a picture at least %dx%d.', $pieceSize, 3 * $this->span + 20, $this->span + 8,
            ));
        }

        if ($tolerance < 1 || $tolerance > 10) {
            throw new InvalidArgumentException(sprintf('The slider CAPTCHA tolerance must be between 1 and 10 pixels, %d given.', $tolerance));
        }

        $positions = $this->lastX() - $this->firstX() + 1;
        $blind = (2 * $tolerance + 1) / $positions;

        if ($blind > self::MAX_BLIND_RATE) {
            throw new InvalidArgumentException(sprintf(
                'The slider CAPTCHA would let a blind guess pass %.1f%% of the time (a tolerance of %d pixels over %d positions); at most %d%% is allowed: lower the tolerance, or widen the picture or shrink the piece.',
                $blind * 100, $tolerance, $positions, (int) (self::MAX_BLIND_RATE * 100),
            ));
        }

        if ($ttl < 1) {
            throw new InvalidArgumentException(sprintf('The slider CAPTCHA lifetime must be at least one second, %d given.', $ttl));
        }

        if ($minDuration < 0 || $minDuration > 5000 || $minDuration >= $ttl * 1000) {
            throw new InvalidArgumentException(sprintf('The slider CAPTCHA minimum duration must be between 0 and 5000 milliseconds and shorter than the lifetime, %d given.', $minDuration));
        }

        if ($maxMisses < 0 || $maxMisses > 100) {
            throw new InvalidArgumentException(sprintf('The slider CAPTCHA miss limit must be between 0 (off) and 100, %d given.', $maxMisses));
        }

        if ($missWindow < 60 || $missWindow > 86400) {
            throw new InvalidArgumentException(sprintf('The slider CAPTCHA miss window must be between 60 and 86400 seconds, %d given.', $missWindow));
        }

        if ($ipv6Prefix < 1 || $ipv6Prefix > 128) {
            throw new InvalidArgumentException(sprintf('The slider CAPTCHA IPv6 prefix must be between 1 and 128 bits, %d given.', $ipv6Prefix));
        }

        if ($cacheDirectory === '') {
            throw new InvalidArgumentException('The slider CAPTCHA cache directory must be a path, or null for none.');
        }

        foreach ($backgrounds as $file) {
            self::assertPicture($file);
        }

        $this->secret = $secret;
        $this->backgrounds = $backgrounds;
    }

    /**
     * The slider's styles, for a <style> element in the page's <head>.
     * Shieldon's challenge layout includes them; a page of your own must
     * too, or the puzzle is not laid out.
     */
    public function styles(): string
    {
        $css = file_get_contents(self::STYLESHEET);

        if ($css === false || stripos($css, '</style') !== false) {
            // @codeCoverageIgnoreStart
            throw new LogicException('The slider CAPTCHA stylesheet is missing or ends its <style> element early.');
            // @codeCoverageIgnoreEnd
        }

        return $css;
    }

    /**
     * The picture with its gap, the piece (a column as high as the
     * picture, transparent but for the piece at the gap's height, so
     * only x moves), the track, a refresh button, the status line, the
     * answer fields and the inlined script. The track and refresh button
     * stay hidden until the script runs; until then the status line says
     * what to do when it does not. A client over the miss limit gets only
     * the status line, saying how long to wait at most: the window counts
     * from its first try, and the store cannot say how much of it is
     * left, so :minutes in the text is the whole window, rounded up.
     *
     * The picture and the track are left to right on a right-to-left
     * page too: the answer is the gap's x from the picture's left edge,
     * the handle moves the way the piece does, and the arrow keys follow
     * them (Right moves right). The track's text keeps its own direction.
     */
    public function form(Visitor $visitor, FormOptions $options): string
    {
        $text = fn (string $key, string $default): string => Html::escape($options->text('slider.'.$key, $default));

        if ($this->maxMisses > 0 && $this->counters->get($this->missKey($visitor)) >= $this->maxMisses) {
            return sprintf(
                '<div class="shieldon-slider-captcha" data-locked="true"><p class="shieldon-slider-status" role="status" aria-live="polite">%s</p></div>',
                str_replace(':minutes', (string) (int) ceil($this->missWindow / 60), $text('locked', 'Too many wrong tries. Please wait up to :minutes min, then reload the page.')),
            );
        }

        $x = random_int($this->firstX(), $this->lastX());
        $y = random_int(4, $this->height - $this->span - 4);
        [$picture, $type, $piece] = $this->draw($x, $y, $this->decoy($x));

        $nonce = bin2hex(random_bytes(16));
        $expires = (string) ($this->clock->now()->getTimestamp() + $this->ttl);
        $answerMac = $this->mac('answer', $nonce, $expires, $visitor->ip, (string) $x);
        $token = implode('.', [$nonce, $expires, $this->mac('token', $nonce, $expires, $visitor->ip, $answerMac), $answerMac]);

        return sprintf(
            '<div class="shieldon-slider-captcha" data-max="%d" data-submit="%s" data-hint="%s" data-done="%s" data-ready="%s">'
            .'<div class="shieldon-slider-panel" dir="ltr">'
            .'<img class="shieldon-slider-picture" src="data:%s;base64,%s" alt="%s" width="%d" height="%d">'
            .'<img class="shieldon-slider-piece" src="data:image/png;base64,%s" alt="" width="%d" height="%d">'
            .'<button type="button" class="shieldon-slider-refresh" aria-label="%s" title="%s" hidden>%s</button>'
            .'</div>'
            .'<div class="shieldon-slider-track" dir="ltr" hidden>'
            .'<span class="shieldon-slider-label" dir="auto" aria-hidden="true">%s</span>'
            .'<div class="shieldon-slider-rail"><div class="shieldon-slider-fill"></div>'
            .'<div class="shieldon-slider-handle" role="slider" tabindex="0" aria-label="%s" aria-valuemin="0" aria-valuemax="%d" aria-valuenow="0"></div>'
            .'</div></div>'
            .'<p class="shieldon-slider-status" role="status" aria-live="polite">%s</p>'
            .'<input type="hidden" name="%s" value="">'
            .'<input type="hidden" name="%s" value="">'
            .'<input type="hidden" name="%s" value="">'
            .'<input type="hidden" name="%s" value="%s">'
            .'</div>%s',
            $this->width - $this->span,
            $options->retry ? 'manual' : 'auto',
            $text('hint', 'Drag the slider, or move it with the arrow keys and press Enter, to fit the piece into the gap.'),
            $text('done', 'Sending your answer…'),
            $text('ready', 'Press the button to send your answer.'),
            $type,
            base64_encode($picture),
            $text('alt', 'A picture with a piece cut out'),
            $this->width,
            $this->height,
            base64_encode($piece),
            $this->span,
            $this->height,
            $text('refresh', 'Get a new puzzle'),
            $text('refresh', 'Get a new puzzle'),
            self::REFRESH_ICON,
            $text('track', 'Drag to fit the piece'),
            $text('handle', 'Position of the piece'),
            $this->width - $this->span,
            $text('blocked', "This check runs a script in your browser. If this message stays, JavaScript is off or blocked: turn it on and reload the page, or, if it is on, the site's security settings are blocking the check; please contact the site."),
            self::ANSWER,
            self::DURATION,
            self::TRAIL,
            self::TOKEN,
            $token,
            Html::script(self::SCRIPT, $options->nonce),
        );
    }

    public function verify(Visitor $visitor, array $input): bool
    {
        $x = $input[self::ANSWER] ?? null;
        $token = $input[self::TOKEN] ?? null;
        $duration = $input[self::DURATION] ?? null;
        $trail = $input[self::TRAIL] ?? null;

        if (! is_string($x) || ! is_string($token) || ! is_string($duration) || ! is_string($trail)
            || strlen($trail) > self::MAX_TRAIL_LENGTH
            || preg_match('/^(0|[1-9][0-9]{0,3})\z/', $x) !== 1 || (int) $x > $this->width - $this->span
            || preg_match('/^(0|[1-9][0-9]{0,6})\z/', $duration) !== 1
            || ($trail !== self::KEYBOARD && preg_match(self::TRAIL_PATTERN, $trail) !== 1)
            || preg_match(self::TOKEN_PATTERN, $token, $parts) !== 1) {
            return false;
        }

        [, $nonce, $expires, $tokenMac, $answerMac] = $parts;
        $left = (int) $expires - $this->clock->now()->getTimestamp();

        if ($left <= 0 || $left > $this->ttl + self::CLOCK_SKEW || ! hash_equals($this->mac('token', $nonce, $expires, $visitor->ip, $answerMac), $tokenMac)) {
            return false;
        }

        // Spend the token before looking at the answer, so a wrong answer
        // or a failed drag check costs the puzzle too. A token sent again
        // (a reload that re-posts the form) stops here, before the miss
        // count: it is not a new try.
        if ($this->counters->increment('shieldon:captcha:slider:'.$nonce, $left) !== 1) {
            return false;
        }

        $misses = $this->missKey($visitor);

        // Then reserve a try, with one atomic increment, before the answer
        // is looked at, so answers posted at once each take a try as they
        // arrive; reading the count and adding the miss after the verdict
        // let them all through. The count lives $missWindow seconds from
        // the first try; a store that extends it on each try only makes
        // the wait longer.
        if ($this->maxMisses > 0 && $this->counters->increment($misses, $this->missWindow) > $this->maxMisses) {
            return false;
        }

        $match = false;

        for ($candidate = (int) $x - $this->tolerance; $candidate <= (int) $x + $this->tolerance; $candidate++) {
            $match = hash_equals($this->mac('answer', $nonce, $expires, $visitor->ip, (string) $candidate), $answerMac) || $match;
        }

        if ($match && $this->moved((int) $x, (int) $duration, $trail)) {
            if ($this->maxMisses > 0) {
                $this->counters->forget($misses);
            }

            return true;
        }

        // A miss keeps the try it reserved.
        return false;
    }

    private function firstX(): int
    {
        return $this->span + 10;
    }

    private function lastX(): int
    {
        return $this->width - $this->span - 4;
    }

    private function missKey(Visitor $visitor): string
    {
        return 'shieldon:captcha:slider:misses:'.IpAddress::clientKey($visitor->ip, $this->ipv6Prefix);
    }

    /**
     * The drag checks: how long it took, and for a pointer, its trail.
     */
    private function moved(int $x, int $duration, string $trail): bool
    {
        if ($duration < $this->minDuration || $duration > $this->ttl * 1000) {
            return false;
        }

        if ($trail === self::KEYBOARD) {
            return true;
        }

        $points = array_map(
            fn (string $point): array => array_map(intval(...), explode(',', $point)),
            explode(';', $trail),
        );

        if (count($points) < self::MIN_TRAIL_POINTS) {
            return false;
        }

        $first = $points[0];
        $last = $points[count($points) - 1];

        if ($last[0] <= $first[0] || $last[0] > $duration || abs($last[1] - $x) > $this->tolerance) {
            return false;
        }

        $drift = [];
        $speeds = [];

        for ($i = 1; $i < count($points); $i++) {
            [$time, $position, $offset] = $points[$i];
            [$before, $from] = $points[$i - 1];

            if ($time < $before) {
                return false;
            }

            if ($time > $before) {
                $speeds[] = ($position - $from) / ($time - $before);
            }

            $drift[$offset] = true;
        }

        $drift[$first[2]] = true;

        // A hand drifts up or down, or changes speed; a scripted line at an
        // even speed does neither.
        return count($drift) > 1 || ($speeds !== [] && max($speeds) - min($speeds) >= 0.01);
    }

    private function mac(string $purpose, string ...$values): string
    {
        $mac = hash_hmac('sha256', implode("\n", ['shieldon-slider-captcha-v1', $purpose, ...$values]), $this->secret, true);

        return rtrim(strtr(base64_encode($mac), '+/', '-_'), '=');
    }

    /**
     * Checks the file's header only, so a picture too large to decode is
     * refused here and not on a visitor's page.
     *
     * @throws InvalidArgumentException when the file is not a picture GD can read, or is too large.
     */
    private static function assertPicture(string $file): void
    {
        $types = [IMAGETYPE_JPEG => IMG_JPG, IMAGETYPE_PNG => IMG_PNG, IMAGETYPE_GIF => IMG_GIF, IMAGETYPE_WEBP => IMG_WEBP];
        $info = is_file($file) && is_readable($file) ? @getimagesize($file) : false;

        if ($info === false || ! isset($types[$info[2]]) || (imagetypes() & $types[$info[2]]) === 0) {
            throw new InvalidArgumentException(sprintf('The slider CAPTCHA background "%s" must be a readable JPEG, PNG, GIF or WebP file that GD supports.', $file));
        }

        if ($info[0] * $info[1] > self::MAX_BACKGROUND_PIXELS) {
            throw new InvalidArgumentException(sprintf(
                'The slider CAPTCHA background "%s" is %dx%d pixels; at most %d megapixels are taken, since decoding a larger picture may not fit in memory. Scale it down, to about twice the puzzle\'s size.',
                $file, $info[0], $info[1], intdiv(self::MAX_BACKGROUND_PIXELS, 1_000_000),
            ));
        }
    }

    /**
     * Where a decoy gap goes: right of the real one and clear of it, or
     * null when there is no room there. It is for people, not against
     * machines (see the class's notes). Never on the left: a visitor
     * drags from the left and would meet it first, on a small screen
     * where the two are hard to tell apart, and a drop there is a miss.
     *
     * @return array{int, int}|null
     */
    private function decoy(int $x): ?array
    {
        $from = $x + $this->span + 4;

        if ($from > $this->lastX()) {
            return null;
        }

        return [random_int($from, $this->lastX()), random_int(4, $this->height - $this->span - 4)];
    }

    /**
     * The picture with the gap at ($x, $y) and the decoy, and the piece
     * as a column with alpha.
     *
     * The gap's look changes with every render (how dark, tinted towards
     * which colour, how noisy, how bright and wide its rim), and so does
     * the piece's outline, so the gap is never the piece times a fixed
     * factor: that defeats a fixed-ratio comparison, nothing more. The
     * decoy is fainter and to the right, so it does not fool a script
     * that takes the darkest or the leftmost gap.
     *
     * @param  array{int, int}|null  $decoy
     * @return array{string, string, string} The picture, its MIME type, the piece.
     */
    private function draw(int $x, int $y, ?array $decoy): array
    {
        [$picture, $photo] = $this->picture();

        $piece = $this->canvas($this->span, $this->height);
        imagealphablending($piece, false);
        imagesavealpha($piece, true);
        imagefilledrectangle($piece, 0, 0, $this->span - 1, $this->height - 1, $this->color($piece, 0, 0, 0, 127));

        $edgeLight = $this->between(0.45, 0.8);
        $edgeWidth = $this->between(1.2, 2.6);
        $outline = random_int(0, 40) << 16 | random_int(0, 40) << 8 | random_int(20, 60);
        $outlineStrength = $this->between(0.3, 0.6);
        [$outside, $inside] = $this->shape(false);

        // Colours are packed by hand (alpha << 24 | red << 16 | green << 8 |
        // blue, as GD does for true-colour images): these loops run for
        // every pixel of the piece, and a call per pixel would be most of
        // the cost of form().
        foreach ($outside as [$i, $j, $distance]) {
            // An outline outside the piece, so it shows on any picture.
            imagesetpixel($piece, $i, $y + $j, $this->alpha($outlineStrength * (3.0 - $distance) / 2.5) << 24 | $outline);
        }

        foreach ($inside as [$i, $j, $distance, $cover]) {
            $rgb = imagecolorat($picture, $x + $i, $y + $j);
            $edge = $distance > -$edgeWidth ? $edgeLight : 0.0;
            $red = ($rgb >> 16) & 0xFF;
            $green = ($rgb >> 8) & 0xFF;
            $blue = $rgb & 0xFF;
            imagesetpixel($piece, $i, $y + $j, $this->alpha($cover) << 24
                | (int) ($red + (255 - $red) * $edge) << 16 | (int) ($green + (255 - $green) * $edge) << 8 | (int) ($blue + (255 - $blue) * $edge));
        }

        $darken = $this->between(0.3, 0.55);
        $rimLight = $this->between(0.3, 0.6);
        $look = [$this->hue(), $this->between(0.0, 0.25), random_int(6, 18), $this->between(1.2, 2.6)];
        $this->cut($picture, $x, $y, $inside, $darken, $rimLight, ...$look);

        if ($decoy !== null) {
            // Fainter, and of another shape (the piece turned upside down),
            // so a person sees at once which gap the piece fits.
            $this->cut($picture, $decoy[0], $decoy[1], $this->shape(true)[1], $darken * 0.45, $rimLight * 0.4, ...$look);
        }

        return $photo && (imagetypes() & IMG_JPG) !== 0
            ? [$this->jpeg($picture), 'image/jpeg', $this->png($piece, false)]
            : [$this->png($picture, true), 'image/png', $this->png($piece, false)];
    }

    /**
     * Cut a gap into the picture at ($x, $y): the picture's colour
     * darkened, tinted and grained inside, lightened along the rim.
     *
     * @param  list<array{int, int, float, float}>  $pixels  The inside of the shape, from shape().
     * @param  array{int, int, int}  $tint
     */
    private function cut(GdImage $picture, int $x, int $y, array $pixels, float $darken, float $rimLight, array $tint, float $tintAmount, int $grain, float $rimWidth): void
    {
        // Inside: colour × keep + tint × amount, worked out once.
        $keep = (1 - $darken) * (1 - $tintAmount);
        [$tintRed, $tintGreen, $tintBlue] = [$tint[0] * $tintAmount, $tint[1] * $tintAmount, $tint[2] * $tintAmount];

        foreach ($pixels as [$i, $j, $distance, $cover]) {
            $rgb = imagecolorat($picture, $x + $i, $y + $j);
            $red = ($rgb >> 16) & 0xFF;
            $green = ($rgb >> 8) & 0xFF;
            $blue = $rgb & 0xFF;

            if ($distance > -$rimWidth) {
                $light = $rimLight * $cover;
                $red += (255 - $red) * $light;
                $green += (255 - $green) * $light;
                $blue += (255 - $blue) * $light;
            } else {
                // Grain, not secrecy: mt_rand() is cheap enough per pixel.
                $noise = mt_rand(-$grain, $grain);
                $red = $red * $keep + $tintRed + $noise;
                $green = $green * $keep + $tintGreen + $noise;
                $blue = $blue * $keep + $tintBlue + $noise;
            }

            imagesetpixel($picture, $x + $i, $y + $j, max(0, min(255, (int) $red)) << 16 | max(0, min(255, (int) $green)) << 8 | max(0, min(255, (int) $blue)));
        }
    }

    /**
     * The pixels of the piece's column near its shape, worked out once per
     * piece size and process: those of the outline outside it ([i, j,
     * distance]) and those inside it ([i, j, distance, cover], cover being
     * how much of the pixel the shape covers). Turned is the decoy's
     * shape, the piece upside down.
     *
     * @return array{list<array{int, int, float}>, list<array{int, int, float, float}>}
     */
    private function shape(bool $turned): array
    {
        /** @var array<string, array{list<array{int, int, float}>, list<array{int, int, float, float}>}> $shapes */
        static $shapes = [];

        $key = $this->pieceSize.($turned ? 't' : '');

        if (isset($shapes[$key])) {
            return $shapes[$key];
        }

        $outside = [];
        $inside = [];

        for ($j = 0; $j < $this->span; $j++) {
            for ($i = 0; $i < $this->span; $i++) {
                $distance = $turned ? $this->distance($this->span - 1 - $i, $this->span - 1 - $j) : $this->distance($i, $j);

                if ($distance > 0.5 && $distance < 3.0) {
                    $outside[] = [$i, $j, $distance];
                } elseif ($distance <= 0.5) {
                    $inside[] = [$i, $j, $distance, max(0.0, min(1.0, 0.5 - $distance))];
                }
            }
        }

        return $shapes[$key] = [$outside, $inside];
    }

    /**
     * How far (i, j) of the piece's column is outside the piece, in
     * pixels; negative inside. The piece is a square with a round tab on
     * its top and right sides and a round notch in its left side: the
     * union of a box and two circles, less a third circle.
     */
    private function distance(int $i, int $j): float
    {
        $size = $this->pieceSize;
        $tab = $this->tab;
        // The square's corner, below the top tab and inside the padding.
        $left = self::PADDING;
        $top = self::PADDING + $tab;
        $px = $i + 0.5 - $left;
        $py = $j + 0.5 - $top;

        $dx = max(-$px, $px - $size, 0.0);
        $dy = max(-$py, $py - $size, 0.0);
        $inside = min(max(-$px, $px - $size, -$py, $py - $size), 0.0);
        $box = sqrt($dx * $dx + $dy * $dy) + $inside;

        $topTab = hypot($px - $size / 2, $py) - $tab;
        $rightTab = hypot($px - $size, $py - $size / 2) - $tab;
        $notch = hypot($px, $py - $size / 2) - $tab * 0.8;

        return max(min($box, $topTab, $rightTab), -$notch);
    }

    /**
     * The picture to cut the puzzle from, and whether it is a photo of the
     * site's.
     *
     * @return array{GdImage, bool}
     */
    private function picture(): array
    {
        if ($this->backgrounds === []) {
            return [$this->paint(), false];
        }

        return [$this->crop($this->background($this->backgrounds[random_int(0, count($this->backgrounds) - 1)])), true];
    }

    /**
     * A picture drawn from scratch: a gradient between two random colours,
     * overlapping translucent shapes and a little grain, so the gap is not
     * the only edge in it.
     */
    private function paint(): GdImage
    {
        $image = $this->canvas($this->width, $this->height);
        [$from, $to] = [$this->hue(), $this->hue()];

        // Bands of four rows: a smooth enough gradient at a quarter of the calls.
        for ($row = 0; $row < $this->height; $row += 4) {
            $t = $row / max(1, $this->height - 1);
            imagefilledrectangle($image, 0, $row, $this->width - 1, $row + 3, $this->color(
                $image, $this->mix($from[0], $to[0], $t), $this->mix($from[1], $to[1], $t), $this->mix($from[2], $to[2], $t),
            ));
        }

        imagealphablending($image, true);

        for ($i = random_int(14, 20); $i > 0; $i--) {
            [$r, $g, $b] = $this->hue();
            $color = $this->color($image, $r, $g, $b, random_int(40, 90));
            $cx = random_int(0, $this->width);
            $cy = random_int(0, $this->height);
            $size = random_int(intdiv($this->height, 6), $this->height);

            match (random_int(0, 2)) {
                0 => imagefilledellipse($image, $cx, $cy, $size, random_int(intdiv($size, 2), $size), $color),
                1 => imagefilledrectangle($image, $cx, $cy, $cx + $size, $cy + intdiv($size, 2), $color),
                default => imagefilledpolygon($image, [
                    $cx, $cy,
                    $cx + random_int(-$size, $size), $cy + random_int(-$size, $size),
                    $cx + random_int(-$size, $size), $cy + random_int(-$size, $size),
                ], $color),
            };
        }

        for ($i = intdiv($this->width * $this->height, 40); $i > 0; $i--) {
            // GD's packed colour, as in draw(): a translucent grey.
            imagesetpixel($image, mt_rand(0, $this->width - 1), mt_rand(0, $this->height - 1), 100 << 24 | mt_rand(0, 255) * 0x010101);
        }

        imagealphablending($image, false);

        return $image;
    }

    /**
     * A background file, decoded once and scaled down to cover twice the
     * picture (enough for a varied crop), kept for the rest of the process.
     * Where a process lives for one request (PHP-FPM), give $cacheDirectory
     * to keep the scaled copy there too, so the full picture is decoded
     * once per server rather than once per request.
     */
    private function background(string $file): GdImage
    {
        /** @var array<string, GdImage> $pictures */
        static $pictures = [];

        $stamp = implode('|', [realpath($file), filemtime($file), filesize($file), $this->width, $this->height]);

        if (isset($pictures[$stamp])) {
            return $pictures[$stamp];
        }

        $info = getimagesize($file);
        [$sourceWidth, $sourceHeight] = $info === false ? [0, 0] : $info;
        $scale = $sourceWidth > 0 && $sourceHeight > 0 ? min(1.0, max(2 * $this->width / $sourceWidth, 2 * $this->height / $sourceHeight)) : 1.0;
        $size = [max(1, (int) ceil($sourceWidth * $scale)), max(1, (int) ceil($sourceHeight * $scale))];
        // A smaller picture is decoded as quickly as its copy would be.
        $cache = $scale < 1.0 ? $this->cacheFile($file, $stamp) : null;
        $scaled = $cache === null ? null : $this->cached($cache[0], $size);

        if ($scaled === null) {
            $source = imagecreatefromstring((string) file_get_contents($file));

            if (! $source instanceof GdImage) {
                // @codeCoverageIgnoreStart
                // The constructor read the header; only a truncated or
                // corrupt body gets here.
                throw new RuntimeException(sprintf('GD could not read the slider CAPTCHA background "%s".', $file));
                // @codeCoverageIgnoreEnd
            }

            $scaled = $scale < 1.0 ? imagescale($source, ...$size) : $source;
            $scaled = $scaled instanceof GdImage ? $scaled : $source;

            if ($cache !== null) {
                $this->keep($scaled, ...$cache);
            }
        }

        return $pictures[$stamp] = $scaled;
    }

    /**
     * Where a background's scaled copy is kept, and the start of the
     * names of every copy of that file, or null with no cache directory.
     * The name's first half stands for the file, its second for its
     * version and the puzzle's size, so a new version's copy, or one for
     * a new size, is written beside the old one, which keep() removes.
     * Both are keyed with the secret: nobody can work out a name to plant
     * a picture under.
     *
     * @return array{string, string}|null
     */
    private function cacheFile(string $file, string $stamp): ?array
    {
        if ($this->cacheDirectory === null) {
            return null;
        }

        $family = 'shieldon-slider-'.substr(hash_hmac('sha256', (string) realpath($file), $this->secret), 0, 24).'-';
        $name = $family.substr(hash_hmac('sha256', $stamp, $this->secret), 0, 16).'.png';

        return [rtrim($this->cacheDirectory, '/\\').DIRECTORY_SEPARATOR.$name, $family];
    }

    /**
     * A kept copy, if it can be trusted: owned by this process's user (on
     * systems with owners), a PNG and exactly the size the copy has, so
     * a file left by someone else, or a huge one, is not decoded. Else
     * null, and the background is decoded again.
     *
     * @param  array{int, int}  $size
     */
    private function cached(string $cache, array $size): ?GdImage
    {
        if (! is_file($cache)) {
            return null;
        }

        // posix_geteuid(), not getmyuid(): the latter is the owner of the
        // script file, not the user the process runs as.
        if (function_exists('posix_geteuid') && @fileowner($cache) !== posix_geteuid()) {
            // @codeCoverageIgnoreStart
            return null;
            // @codeCoverageIgnoreEnd
        }

        $info = @getimagesize($cache);

        if ($info === false || $info[2] !== IMAGETYPE_PNG || [$info[0], $info[1]] !== $size) {
            return null;
        }

        $image = @imagecreatefrompng($cache);

        return $image instanceof GdImage ? $image : null;
    }

    /**
     * Writes a scaled copy, readable by this process's user alone, under
     * a temporary name then renamed into place, so a reader never meets
     * half a file; then removes the other copies of the same file (older
     * versions, other sizes). The directory is made when missing, with
     * the default mode less the umask, as Laravel's file cache makes its
     * own: whoever runs the site must be able to write it, and the copies'
     * owner, checked by cached(), is what keeps a planted file out. A
     * failure leaves no file behind and only costs the next process a
     * decode; shieldon:doctor warns when the directory is not writable.
     */
    private function keep(GdImage $image, string $cache, string $family): void
    {
        $directory = dirname($cache);

        if (! is_dir($directory) && ! @mkdir($directory, 0777, true) && ! is_dir($directory)) {
            return;
        }

        $partial = $cache.'.'.bin2hex(random_bytes(4));

        if (! @imagepng($image, $partial, 6) || ! @chmod($partial, 0600) || ! @rename($partial, $cache)) {
            // @codeCoverageIgnoreStart
            if (is_file($partial)) {
                @unlink($partial);
            }
            // @codeCoverageIgnoreEnd

            return;
        }

        // Names compared as strings: a directory such as "[x]" would be a
        // pattern to glob().
        foreach (@scandir($directory) ?: [] as $name) {
            if (str_starts_with($name, $family) && str_ends_with($name, '.png') && $name !== basename($cache)) {
                @unlink($directory.DIRECTORY_SEPARATOR.$name);
            }
        }
    }

    /**
     * A background, scaled to cover the picture and cropped at a random
     * place.
     */
    private function crop(GdImage $source): GdImage
    {
        $scale = max($this->width / imagesx($source), $this->height / imagesy($source));
        $cropWidth = min(imagesx($source), (int) ceil($this->width / $scale));
        $cropHeight = min(imagesy($source), (int) ceil($this->height / $scale));
        $image = $this->canvas($this->width, $this->height);
        imagecopyresampled(
            $image, $source, 0, 0,
            random_int(0, imagesx($source) - $cropWidth), random_int(0, imagesy($source) - $cropHeight),
            $this->width, $this->height, $cropWidth, $cropHeight,
        );

        return $image;
    }

    /**
     * A random colour, neither too dark nor too pale.
     *
     * @return array{int<0, 255>, int<0, 255>, int<0, 255>}
     */
    private function hue(): array
    {
        return [random_int(40, 220), random_int(40, 220), random_int(40, 220)];
    }

    private function between(float $min, float $max): float
    {
        return $min + ($max - $min) * random_int(0, 1000) / 1000;
    }

    /**
     * GD's alpha (0 opaque, 127 transparent) for an opacity from 0 to 1.
     *
     * @return int<0, 127>
     */
    private function alpha(float $opacity): int
    {
        return max(0, min(127, 127 - (int) round(127 * $opacity)));
    }

    /**
     * @return int<0, 255>
     */
    private function mix(int $from, int $to, float $amount): int
    {
        return max(0, min(255, (int) round($from + ($to - $from) * $amount)));
    }

    /**
     * A PNG. A drawn picture goes down to 256 colours first: a full-colour
     * PNG of a grainy picture is about three times the size. The piece
     * keeps its full colours and alpha; it is small.
     */
    private function png(GdImage $image, bool $palette): string
    {
        if ($palette) {
            imagetruecolortopalette($image, false, 256);
        }

        ob_start();
        // Level 6 compresses nearly as well as 9 at half the CPU.
        imagepng($image, null, 6);

        return (string) ob_get_clean();
    }

    /**
     * A JPEG, for photos, which 256 colours would band.
     *
     * @codeCoverageIgnore The test images' GD has no JPEG; SliderCaptchaTest skips this path there.
     */
    private function jpeg(GdImage $image): string
    {
        ob_start();
        imagejpeg($image, null, 70);

        return (string) ob_get_clean();
    }

    private function canvas(int $width, int $height): GdImage
    {
        $image = imagecreatetruecolor(max(1, $width), max(1, $height));

        return $image instanceof GdImage ? $image : throw new RuntimeException('GD could not create the slider CAPTCHA image.');
    }

    /**
     * @param  int<0, 255>  $red
     * @param  int<0, 255>  $green
     * @param  int<0, 255>  $blue
     * @param  int<0, 127>  $alpha
     */
    private function color(GdImage $image, int $red, int $green, int $blue, int $alpha = 0): int
    {
        $color = imagecolorallocatealpha($image, $red, $green, $blue, $alpha);

        return is_int($color) ? $color : throw new RuntimeException('GD could not allocate a slider CAPTCHA color.');
    }
}
