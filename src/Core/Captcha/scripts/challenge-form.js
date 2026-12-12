/*
 * Shieldon CAPTCHA scripts: the shared part.
 *
 * Html::script() inlines this file before every driver script and passes
 * its exports to the driver's start(element, lib), so each self-hosted
 * driver (the proof-of-work check, later the slider) handles the
 * challenge form the same way without a copy of this code.
 */
'use strict';

/**
 * The challenge form around a driver's element: what every self-hosted
 * driver's script does with it (block sending until solved, switch the
 * submit buttons, submit). Buttons are looked up when used, so those
 * after the element count too.
 *
 * @param {HTMLElement} container
 */
function challengeForm(container) {
  var form = container.closest('form');
  var ready = false;

  if (form) {
    // Nothing to send before the driver is done.
    form.addEventListener('submit', function (event) {
      if (!ready) {
        event.preventDefault();
      }
    });
  }

  return {
    /**
     * Turn the submit buttons on or off, and let the form be sent or not.
     *
     * @param {boolean} enabled
     */
    allow: function (enabled) {
      ready = enabled;

      if (!form) {
        return;
      }

      /** @type {(HTMLButtonElement | HTMLInputElement)[]} */
      var buttons = Array.prototype.slice.call(form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]'));

      buttons.forEach(function (button) {
        button.disabled = !enabled;
      });
    },

    /** Send the form, with its buttons left off so it is not sent twice. */
    submit: function () {
      if (!form) {
        return;
      }

      ready = true;

      if (typeof form.requestSubmit === 'function') {
        form.requestSubmit();
      } else {
        form.submit();
      }
    },
  };
}

module.exports = { challengeForm: challengeForm };
