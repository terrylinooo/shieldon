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
    // Without its leading comment.
    $lib = substr($lib, (int) strpos($lib, "'use strict';"));

    expect($html)->toStartWith('<script nonce="n&quot;0">(function (shieldonElement) {')
        ->toEndWith("})(document.currentScript.previousElementSibling);\n</script>")
        ->toContain("var shieldonLib = (function (module) {\n    ".$lib."\n    return module.exports;")
        ->toContain("var shieldonDriver = (function (module) {\n    module.exports = { start: function (element, lib) {} };\n    return module.exports;")
        ->toContain("document.addEventListener('DOMContentLoaded', function () { shieldonDriver.start(shieldonElement, shieldonLib); });")
        ->not->toContain('shieldon:lib')
        ->not->toContain('shieldon:driver')
        ->and(Html::script($file, null))->toStartWith('<script>(function')
        ->and(Html::script($file, ''))->toStartWith('<script>(function');

    unlink($file);
});

it('leaves out the leading comment of each script, and only that one', function () {
    $file = captchaScript("\n/*\n * What this file does.\n */\n'use strict';\n/* a later comment */\nmodule.exports = {};\n");
    $html = Html::script($file, null);

    expect($html)->toContain("var shieldonDriver = (function (module) {\n    'use strict';\n/* a later comment */\nmodule.exports = {};\n")
        ->not->toContain('What this file does.')
        ->not->toContain('The <script> Html::script() renders')
        ->not->toContain('Shieldon CAPTCHA scripts: the shared part.');

    unlink($file);
});

it('checks only what goes into the page', function () {
    // The leading comment is left out, so what it says cannot end the element.
    $file = captchaScript("/* An example: </script> */\nmodule.exports = {};");

    expect(Html::script($file, null))->not->toContain('An example');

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
    'after the leading comment' => ["/* fine */\nvar html = '</script>';"],
])->throws(LogicException::class, 'must not contain "</script" or "<!--".');
