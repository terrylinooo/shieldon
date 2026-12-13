<?php

declare(strict_types=1);

namespace Shieldon\Core\Captcha;

use GdImage;
use InvalidArgumentException;
use RuntimeException;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Inspection\Visitor;

/**
 * A CAPTCHA drawn with GD: the visitor types the characters in an image.
 * It needs no third-party service and no session.
 *
 * The form carries a signed token instead of server-side state: a random
 * nonce, an expiry, an HMAC that proves Shieldon issued them to this IP,
 * and an HMAC over the same values and the answer. The answer itself is
 * never sent. Each token is good for one try: the first answer posted
 * with it spends it in the CounterStore, right or wrong, so an image
 * cannot be guessed at repeatedly or replayed. Forged tokens are refused
 * before the store is written. The store must be shared by every worker,
 * as for the filters. A token dated up to CLOCK_SKEW seconds beyond the
 * lifetime passes, for servers whose clocks differ a little; the expiry
 * is signed, so this cannot lengthen a token.
 *
 * Answers are case-insensitive and ignore spaces. The default alphabet
 * leaves out look-alikes (0/O, 1/I). An image is no use to visitors who
 * cannot see it; offer them the contact link of the challenge page, or a
 * provider with an audio fallback (reCAPTCHA v2).
 *
 * Every form() call draws a new image with GD, a few milliseconds of CPU:
 * every challenged request and every wrong answer pays it. The challenge
 * route is throttled, but challenged GET requests are not, so a client
 * that keeps hammering a page costs that much per request until its
 * temporary ban escalates or a proxy rate limit stops it.
 */
final readonly class ImageCaptcha implements CaptchaInterface
{
    public const ANSWER = 'shieldon_captcha';

    public const TOKEN = 'shieldon_captcha_token';

    /** Seconds a token may be dated beyond the lifetime, for servers whose clocks differ. */
    public const CLOCK_SKEW = 5;

    private const TOKEN_PATTERN = '/^([a-f0-9]{32})\.(\d{1,12})\.([A-Za-z0-9_-]{43})\.([A-Za-z0-9_-]{43})\z/';

    private string $secret;

    /**
     * @param  string  $secret  At least 16 bytes, kept on the server; the Laravel layer derives it from APP_KEY.
     * @param  int  $ttl  Seconds a visitor has to answer.
     * @param  string  $alphabet  Upper-case letters and digits to draw from.
     *
     * @throws InvalidArgumentException when an option is out of range.
     * @throws RuntimeException when the GD extension is not loaded.
     */
    public function __construct(
        #[\SensitiveParameter] string $secret,
        private CounterStore $counters,
        private Clock $clock,
        private int $length = 6,
        private int $ttl = 600,
        private int $width = 200,
        private int $height = 64,
        private string $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789',
    ) {
        if (! extension_loaded('gd')) {
            // @codeCoverageIgnoreStart
            // The test images have GD, which the image tests need, and an
            // extension cannot be unloaded from a running process.
            throw new RuntimeException('The image CAPTCHA needs the GD extension.');
            // @codeCoverageIgnoreEnd
        }

        if (strlen($secret) < 16) {
            throw new InvalidArgumentException('The image CAPTCHA secret must be at least 16 bytes long.');
        }

        if ($length < 4 || $length > 12) {
            throw new InvalidArgumentException(sprintf('The image CAPTCHA length must be between 4 and 12, %d given.', $length));
        }

        if ($ttl < 1) {
            throw new InvalidArgumentException(sprintf('The image CAPTCHA lifetime must be at least one second, %d given.', $ttl));
        }

        if ($width < 80 || $width > 600 || $height < 30 || $height > 200) {
            throw new InvalidArgumentException('The image CAPTCHA must be 80 to 600 pixels wide and 30 to 200 high.');
        }

        if (preg_match('/^[A-Z0-9]+\z/', $alphabet) !== 1) {
            throw new InvalidArgumentException('The image CAPTCHA alphabet may only contain upper-case letters and digits.');
        }

        $this->secret = $secret;
    }

    public function form(Visitor $visitor, FormOptions $options): string
    {
        $code = '';

        for ($i = 0; $i < $this->length; $i++) {
            $code .= $this->alphabet[random_int(0, strlen($this->alphabet) - 1)];
        }

        $nonce = bin2hex(random_bytes(16));
        $expires = (string) ($this->clock->now()->getTimestamp() + $this->ttl);
        $token = implode('.', [
            $nonce,
            $expires,
            $this->mac('token', $nonce, $expires, $visitor->ip),
            $this->mac('answer', $nonce, $expires, $visitor->ip, $code),
        ]);

        return sprintf(
            '<div class="shieldon-image-captcha">'
            .'<img src="data:image/png;base64,%s" alt="%s" width="%d" height="%d">'
            .'<label for="shieldon-captcha-answer">%s</label>'
            .'<input id="shieldon-captcha-answer" name="%s" type="text" dir="ltr" required autofocus'
            .' autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="%d">'
            .'<input type="hidden" name="%s" value="%s">'
            .'</div>',
            base64_encode($this->draw($code)),
            Html::escape($options->text('image.alt', 'Distorted characters to type into the field below')),
            $this->width,
            $this->height,
            Html::escape($options->text('image.label', 'Type the characters shown in the image')),
            self::ANSWER,
            $this->length * 2,
            self::TOKEN,
            $token,
        );
    }

    public function verify(Visitor $visitor, array $input): bool
    {
        $answer = $input[self::ANSWER] ?? null;
        $token = $input[self::TOKEN] ?? null;

        if (! is_string($answer) || ! is_string($token) || preg_match(self::TOKEN_PATTERN, $token, $parts) !== 1) {
            return false;
        }

        [, $nonce, $expires, $tokenMac, $answerMac] = $parts;
        $left = (int) $expires - $this->clock->now()->getTimestamp();

        if ($left <= 0 || $left > $this->ttl + self::CLOCK_SKEW || ! hash_equals($this->mac('token', $nonce, $expires, $visitor->ip), $tokenMac)) {
            return false;
        }

        // Spend the token before comparing, so a wrong answer costs the image too.
        if ($this->counters->increment('shieldon:captcha:'.$nonce, $left) !== 1) {
            return false;
        }

        $answer = strtoupper((string) preg_replace('/\s+/', '', $answer));

        return strlen($answer) === $this->length
            && hash_equals($this->mac('answer', $nonce, $expires, $visitor->ip, $answer), $answerMac);
    }

    private function mac(string $purpose, string ...$values): string
    {
        $mac = hash_hmac('sha256', implode("\n", ['shieldon-image-captcha-v1', $purpose, ...$values]), $this->secret, true);

        return rtrim(strtr(base64_encode($mac), '+/', '-_'), '=');
    }

    /**
     * Draw the code in GD's built-in font on a small canvas, scale it up
     * so the glyphs blur and stretch, then cross it with noise.
     */
    private function draw(string $code): string
    {
        $step = imagefontwidth(5) + 5;
        $text = $this->canvas($this->length * $step + 8, imagefontheight(5) + 10);
        imagefilledrectangle($text, 0, 0, imagesx($text), imagesy($text), $this->color($text, 248, 250, 252));
        $ink = $this->color($text, 15, 23, 42);

        foreach (str_split($code) as $i => $char) {
            imagestring($text, 5, 4 + $i * $step + random_int(-1, 2), random_int(1, 9), $char, $ink);
        }

        $image = $this->canvas($this->width, $this->height);
        imagecopyresampled($image, $text, 0, 0, 0, 0, $this->width, $this->height, imagesx($text), imagesy($text));

        $noise = $this->color($image, 71, 85, 105);
        imagesetthickness($image, 2);

        for ($i = 0; $i < 5; $i++) {
            imageline(
                $image,
                0, random_int(0, $this->height - 1),
                $this->width - 1, random_int(0, $this->height - 1),
                $noise,
            );
        }

        imagesetthickness($image, 1);

        for ($i = 0; $i < intdiv($this->width * $this->height, 40); $i++) {
            imagesetpixel($image, random_int(0, $this->width - 1), random_int(0, $this->height - 1), $noise);
        }

        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    private function canvas(int $width, int $height): GdImage
    {
        $image = $width > 0 && $height > 0 ? imagecreatetruecolor($width, $height) : false;

        return $image instanceof GdImage ? $image : throw new RuntimeException('GD could not create the CAPTCHA image.');
    }

    /**
     * @param  int<0, 255>  $red
     * @param  int<0, 255>  $green
     * @param  int<0, 255>  $blue
     */
    private function color(GdImage $image, int $red, int $green, int $blue): int
    {
        $color = imagecolorallocate($image, $red, $green, $blue);

        return is_int($color) ? $color : throw new RuntimeException('GD could not allocate a CAPTCHA color.');
    }
}
