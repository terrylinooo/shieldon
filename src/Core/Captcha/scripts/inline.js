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
 */
(function (element) {
  var lib = (function (module) {
    /* shieldon:lib */
    return module.exports;
  })({ exports: {} });
  var driver = (function (module) {
    /* shieldon:driver */
    return module.exports;
  })({ exports: {} });

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { driver.start(element, lib); });
  } else {
    driver.start(element, lib);
  }
})(document.currentScript.previousElementSibling);
