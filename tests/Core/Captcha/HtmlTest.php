<?php

declare(strict_types=1);

use Shieldon\Core\Captcha\Html;

/**
 * A driver script in a temporary file.
 */
function captchaScript(string $source): string
{
    $file = tempnam(sys_get_temp_dir(), 'shieldon-script-');
    file_put_contents($file, $source);

    return $file;
}

it('inlines a driver script after the shared one, each in a scope of its own, and starts it once the page is parsed', function () {
    $file = captchaScript('module.exports = { start: function (element, lib) {} };');
    $html = Html::script($file, 'n"0');
    $lib = (string) file_get_contents(dirname(__DIR__, 3).'/src/Core/Captcha/scripts/challenge-form.js');

    expect($html)->toStartWith('<script nonce="n&quot;0">/*')
        ->toEndWith("})(document.currentScript.previousElementSibling);\n</script>")
        ->toContain("var lib = (function (module) {\n    ".$lib."\n    return module.exports;")
        ->toContain("var driver = (function (module) {\n    module.exports = { start: function (element, lib) {} };\n    return module.exports;")
        ->toContain("document.addEventListener('DOMContentLoaded', function () { driver.start(element, lib); });")
        ->not->toContain('shieldon:lib')
        ->not->toContain('shieldon:driver')
        ->and(Html::script($file, null))->toStartWith('<script>/*')
        ->and(Html::script($file, ''))->toStartWith('<script>/*');

    unlink($file);
});

it('leaves marker comments inside a driver script alone', function () {
    $file = captchaScript('var marker = "/* shieldon:lib */";');

    expect(Html::script($file, null))->toContain('var marker = "/* shieldon:lib */";');

    unlink($file);
});

it('reads each script once per process', function () {
    $file = captchaScript('module.exports = { start: function () {} };');
    $first = Html::script($file, null);
    file_put_contents($file, 'changed');

    expect(Html::script($file, null))->toBe($first);

    unlink($file);
});

it('refuses a script that is missing', function () {
    Html::script(sys_get_temp_dir().'/shieldon-no-such-script.js', null);
})->throws(RuntimeException::class, 'cannot be read.');

it('refuses a script that could end the element early', function (string $source) {
    $file = captchaScript($source);

    try {
        Html::script($file, null);
    } finally {
        unlink($file);
    }
})->with([
    'closing tag' => ['var html = "</SCRIPT>";'],
    'comment opener' => ['var html = "<!--";'],
])->throws(LogicException::class, 'must not contain "</script" or "<!--".');
