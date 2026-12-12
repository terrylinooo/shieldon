/*
 * The <script> Html::script() renders for a driver, without its tags:
 * the shared challenge-form.js and the driver's file, each in a module
 * scope of its own (Html::script() puts them where the two marker
 * comments are), then the driver's start(element, lib) on the element
 * just before the <script>.
 *
 * The element is taken while the parser runs the script, the only time
 * document.currentScript is set; start() waits for the end of parsing,
 * since the form's buttons usually come after the CAPTCHA. Nothing is
 * left in the global scope.
 *
 * A driver works only with start()'s arguments, never with this
 * closure: the names below are prefixed so that no driver variable
 * shadows them or reaches them by accident.
 */
(function (shieldonElement) {
  var shieldonLib = (function (module) {
    /* shieldon:lib */
    return module.exports;
  })({ exports: {} });
  var shieldonDriver = (function (module) {
    /* shieldon:driver */
    return module.exports;
  })({ exports: {} });

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { shieldonDriver.start(shieldonElement, shieldonLib); });
  } else {
    shieldonDriver.start(shieldonElement, shieldonLib);
  }
})(document.currentScript.previousElementSibling);
