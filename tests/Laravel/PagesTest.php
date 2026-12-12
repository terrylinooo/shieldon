<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Shieldon\Core\Captcha\CaptchaInterface;
use Shieldon\Core\Captcha\FormOptions;
use Shieldon\Core\Captcha\HasStyles;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Laravel\Captcha\CaptchaManager;
use Shieldon\Laravel\Http\VerdictResponder;
use Shieldon\Laravel\ShieldonServiceProvider;
use Shieldon\Tests\Core\Fakes\FakeCaptcha;
use Shieldon\Tests\Laravel\Fixtures\FixedVerdict;

beforeEach(function () {
    Route::middleware('shieldon')->get('/protected', fn () => 'welcome');

    config()->set('shieldon.stages', [FixedVerdict::class]);
    config()->set('shieldon.bans.temporary_seconds', null);
    config()->set('shieldon.captcha.driver', 'fake');
    $this->app->make(CaptchaManager::class)->extend('fake', fn () => new FakeCaptcha);

    $this->verdict = function (Verdict $verdict): void {
        $this->app->instance(FixedVerdict::class, new FixedVerdict($verdict));
    };
});

function internalChallenge(): Verdict
{
    return Verdict::challenge(Reason::MinutelyLimit, 'secret-detail', [
        'limit' => 4321,
        'period' => 8765,
        'retry_after' => 90,
        RuleListRule::STORED_RULE => 'temporary_deny',
    ]);
}

it('shows visitors only whitelisted context keys, in HTML and JSON', function () {
    ($this->verdict)(internalChallenge());

    $html = $this->get('/protected')
        ->assertForbidden()
        ->assertHeader('Retry-After', '90')
        ->assertSee('This ends in about 90 seconds.')
        ->getContent();

    foreach (['secret-detail', 'stored_rule', 'temporary_deny', 'minutely_limit', '4321', '8765', 'limit', 'period'] as $internal) {
        expect($html)->not->toContain($internal);
    }

    $this->getJson('/protected')
        ->assertForbidden()
        ->assertHeader('Retry-After', '90')
        ->assertExactJson(['message' => 'Please confirm you are human.', 'action' => 'challenge', 'retry_after' => 90]);
});

it('shows the reason code only when the app opts in', function () {
    config()->set('shieldon.pages.show_reason', true);
    ($this->verdict)(internalChallenge());

    $this->get('/protected')->assertSee('<code>minutely_limit</code>', false)->assertDontSee('secret-detail');
    $this->getJson('/protected')->assertExactJson([
        'message' => 'Please confirm you are human.',
        'action' => 'challenge',
        'retry_after' => 90,
        'reason' => 'minutely_limit',
    ]);
});

it('renders an accessible challenge page that is never cached', function () {
    ($this->verdict)(Verdict::challenge(Reason::MinutelyLimit));

    $response = $this->get('/protected')->assertForbidden();

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->has('Retry-After'))->toBeFalse();
    $response->assertSee('<html lang="en">', false)
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
        ->assertSee('<h1>Unusual activity detected</h1>', false)
        ->assertSee('<input name="answer" aria-label="Answer">', false)
        ->assertSee('<button type="submit" class="button">Continue</button>', false)
        ->assertSee('prefers-color-scheme: dark')
        ->assertSee(':focus-visible')
        ->assertDontSee('role="alert"', false);
});

it('renders the rejection page', function () {
    ($this->verdict)(Verdict::deny(Reason::IpDenied, 'secret-detail'));

    $this->get('/protected')
        ->assertForbidden()
        ->assertSee('<h1>Access denied</h1>', false)
        ->assertDontSee('secret-detail')
        ->assertDontSee('ip_denied');
});

it('renders the queue page with the visitor position', function () {
    ($this->verdict)(Verdict::queue(context: ['position' => 7, 'limit' => 1000]));

    $this->get('/protected')
        ->assertServiceUnavailable()
        ->assertSee('<p role="status">Visitors ahead of you: 7</p>', false)
        ->assertDontSee('1000');

    $this->getJson('/protected')
        ->assertServiceUnavailable()
        ->assertExactJson(['message' => 'This site is busy. Please try again later.', 'action' => 'queue', 'position' => 7]);
});

it('rounds the wait up to minutes and hours', function (int $seconds, string $text) {
    ($this->verdict)(Verdict::deny(Reason::ManualBan, null, ['retry_after' => $seconds]));

    $this->get('/protected')->assertSee($text);
})->with([
    [1, 'about 1 second.'],
    [119, 'about 119 seconds.'],
    [120, 'about 2 minutes.'],
    [3601, 'about 61 minutes.'],
    [7200, 'about 2 hours.'],
]);

it('adds a contact link when configured', function () {
    config()->set('shieldon.pages.contact_url', 'mailto:help@example.com');
    ($this->verdict)(Verdict::deny(Reason::IpDenied));

    $this->get('/protected')->assertSee('<a href="mailto:help@example.com">Contact the site owner</a>', false);
});

it('leaves out and logs a contact link that is not a web or mail address', function () {
    Log::spy();
    config()->set('shieldon.pages.contact_url', 'javascript:alert(1)');
    ($this->verdict)(Verdict::deny(Reason::IpDenied));

    $this->get('/protected')
        ->assertForbidden()
        ->assertSee('<h1>Access denied</h1>', false)
        ->assertDontSee('javascript:')
        ->assertDontSee('Contact the site owner');

    Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, 'shieldon.pages.contact_url'));
});

it('never links the challenge page off the site', function (string $uri, string $returnTo) {
    // Symfony keeps a REQUEST_URI such as "//evil.example/x" as it is.
    $request = Request::create('/protected');
    $request->server->set('REQUEST_URI', $uri);

    $html = app(VerdictResponder::class)->respond($request, Verdict::challenge(Reason::MinutelyLimit))->getContent();

    expect($html)->toContain('<input type="hidden" name="return" value="'.e($returnTo).'">')
        ->toContain('<a href="'.e($returnTo).'">')
        ->not->toContain('evil.example');
})->with([
    'protocol-relative' => ['//evil.example/x', '/'],
    'backslash' => ['/\\evil.example/x', '/'],
    'a path on this site' => ['/protected?page=2&sort=asc', '/protected?page=2&sort=asc'],
]);

it('uses the CSP nonce of the app', function () {
    Vite::useCspNonce('n0nce');
    ($this->verdict)(Verdict::deny(Reason::IpDenied));

    $this->get('/protected')->assertSee('nonce="n0nce"', false);
});

it('inlines the proof-of-work script with the CSP nonce, in the language of the app', function () {
    Vite::useCspNonce('n0nce');
    app()->setLocale('zh_TW');
    config()->set('shieldon.captcha.driver', 'pow');
    ($this->verdict)(Verdict::challenge(Reason::MinutelyLimit));

    $this->get('/protected')
        ->assertForbidden()
        ->assertSee('<script nonce="n0nce">(function (shieldonElement) {', false)
        ->assertSee('data-working="正在檢查您的瀏覽器…" data-done="完成，正在繼續…" data-ready="完成。請按下按鈕繼續。"', false)
        ->assertSee('data-failed="您的瀏覽器無法完成這項驗證。請送出表單，換一個新的驗證。"', false)
        ->assertSee('aria-live="polite">這項驗證會在您的瀏覽器執行一段程式。如果這段訊息一直沒有消失，表示 JavaScript 已關閉或被擋住：請開啟後重新載入頁面；如果已經開啟，就是網站的安全設定擋住了驗證，請與網站聯絡。</p>', false)
        ->assertDontSee('<noscript>', false);
});

it('renders the slider in the language of the app, with its styles under the CSP nonce', function () {
    Vite::useCspNonce('n0nce');
    app()->setLocale('zh_TW');
    config()->set('shieldon.captcha.driver', 'slider');
    ($this->verdict)(Verdict::challenge(Reason::MinutelyLimit));

    $page = $this->get('/protected')
        ->assertForbidden()
        ->assertSee('data-hint="拖動滑桿，或用方向鍵移動後按 Enter，把拼圖移進缺口。" data-done="正在送出答案…" data-ready="請按下按鈕送出答案。"', false)
        ->assertSee('aria-hidden="true">拖動滑桿，把拼圖移進缺口</span>', false)
        ->assertSee('alt="缺了一塊拼圖的圖片"', false)
        ->assertSee('aria-label="換一張拼圖"', false)
        ->assertSee('aria-label="拼圖的位置"', false)
        ->assertSee('<script nonce="n0nce">(function (shieldonElement) {', false)
        ->getContent();

    // The styles go into the layout's <style>, which carries the nonce.
    expect($page)->toMatch('/<style\s+nonce="n0nce"\s*>[^<]*\.shieldon-slider-captcha \{/');
});

it('says in the language of the app how long a client over the slider\'s miss limit waits', function () {
    app()->setLocale('zh_TW');
    config()->set('shieldon.captcha.driver', 'slider');
    config()->set('shieldon.captcha.drivers.slider.max_misses', 1);
    config()->set('shieldon.captcha.drivers.slider.miss_window', 90);
    // The translator hands the texts over as they are: :minutes is the driver's.
    app(CounterStore::class)->increment('shieldon:captcha:slider:misses:127.0.0.1', 90);
    ($this->verdict)(Verdict::challenge(Reason::MinutelyLimit));

    $this->get('/protected')
        ->assertForbidden()
        ->assertSee('錯誤次數太多。請等候最多 2 分鐘，再重新載入頁面。', false);
});

it('puts the styles of any driver that has them into the layout\'s <style>, an app\'s own too', function () {
    Vite::useCspNonce('n0nce');
    $this->app->make(CaptchaManager::class)->extend('styled', fn () => new class implements CaptchaInterface, HasStyles
    {
        public function form(Visitor $visitor, FormOptions $options): string
        {
            return '<div class="styled"></div>';
        }

        public function verify(Visitor $visitor, array $input): bool
        {
            return false;
        }

        public function styles(): string
        {
            return '.styled { color: red; } /* </style><script>alert(1)</script> */';
        }
    });
    config()->set('shieldon.captcha.driver', 'styled');
    ($this->verdict)(Verdict::challenge(Reason::MinutelyLimit));

    $page = $this->get('/protected')->assertForbidden()->getContent();

    expect($page)->toMatch('/<style\s+nonce="n0nce"\s*>[^<]*\.styled \{ color: red; \}/')
        // "</style" escaped, so the driver's CSS cannot end the element.
        ->toContain('.styled { color: red; } /* <\/style><script>alert(1)</script> */')
        ->not->toContain('</style><script>alert(1)');
});

it('gives every driver the translated texts of its own prefix, an app\'s own driver too', function () {
    app()->setLocale('ja');
    // As an app's published language file would add them.
    __('shieldon::pages.challenge.title');
    app('translator')->addLines(['pages.challenge.captcha.mine.hint' => 'ヒント'], 'ja', 'shieldon');
    $this->app->make(CaptchaManager::class)->extend('mine', fn () => new class implements CaptchaInterface
    {
        public function form(Visitor $visitor, FormOptions $options): string
        {
            return implode('|', [
                $options->text('mine.hint', 'Hint'),
                $options->text('image.label', ''),
                $options->text('pow.working', ''),
                $options->text('noscript', ''),
                $options->text('mine.missing', 'English'),
            ]);
        }

        public function verify(Visitor $visitor, array $input): bool
        {
            return false;
        }
    });
    config()->set('shieldon.captcha.driver', 'mine');
    ($this->verdict)(Verdict::challenge(Reason::MinutelyLimit));

    $this->get('/protected')->assertSee(
        'ヒント|画像に表示されている文字を入力してください|ブラウザを確認しています…|この確認には JavaScript が必要です。有効にしてからページを再読み込みしてください。|English',
        false,
    );
});

it('speaks the language of the app', function (string $locale, string $lang, string $heading, string $wait) {
    app()->setLocale($locale);
    ($this->verdict)(Verdict::challenge(Reason::MinutelyLimit, null, ['retry_after' => 300]));

    $this->get('/protected')
        ->assertSee('<html lang="'.$lang.'">', false)
        ->assertSee($heading)
        ->assertSee($wait);
})->with([
    ['zh_TW', 'zh-TW', '偵測到異常的活動', '大約 5 分鐘後結束。'],
    ['zh_CN', 'zh-CN', '检测到异常活动', '大约 5 分钟后结束。'],
    ['ja', 'ja', '通常とは異なるアクセスを検出しました', 'あと約 5 分 で解除されます。'],
]);

it('translates every text in every language', function (string $locale) {
    $flatten = function (array $texts, string $prefix = '') use (&$flatten): array {
        $keys = [];

        foreach ($texts as $key => $value) {
            $keys = [...$keys, ...(is_array($value) ? $flatten($value, $prefix.$key.'.') : [$prefix.$key])];
        }

        return $keys;
    };
    $english = require __DIR__.'/../../resources/lang/en/pages.php';
    $translated = require __DIR__.'/../../resources/lang/'.$locale.'/pages.php';

    expect($flatten($translated))->toBe($flatten($english));
})->with(['zh_TW', 'zh_CN', 'ja']);

it('publishes the views and translations', function (string $tag) {
    expect(ServiceProvider::pathsToPublish(ShieldonServiceProvider::class, $tag))->not->toBeEmpty();
})->with(['shieldon-views', 'shieldon-lang']);
