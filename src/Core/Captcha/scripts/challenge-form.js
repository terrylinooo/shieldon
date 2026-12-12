/*
 * Shieldon CAPTCHA scripts: the shared part.
 *
 * Html::script() inlines this file before every driver script and passes
 * its exports to the driver's start(element, lib), so each self-hosted
 * driver (the proof-of-work check, the slider) handles the challenge form
 * the same way without a copy of this code: the driver does its own work,
 * then calls finish() or fail().
 *
 * The driver's element carries the texts in data attributes (data-done,
 * data-ready, data-failed) and data-submit="manual" on the page shown
 * after a failed try; its status line is the element with role="status".
 */
'use strict';

/**
 * Go to another page. A function of its own so the tests can stand in
 * for it: jsdom cannot navigate.
 *
 * @param {string} url
 */
function navigate(url) {
  window.location.assign(url);
}

/**
 * The challenge form around a driver's element. Buttons are looked up
 * when used, so those after the element count too.
 *
 * @param {HTMLElement} container
 * @param {(url: string) => void} [go] Navigation; the tests pass their own.
 */
function challengeForm(container, go) {
  var form = container.closest('form');
  var data = container.dataset;
  var status = container.querySelector('[role="status"]');
  var ready = false;

  if (form) {
    // Nothing to send before the driver is done.
    form.addEventListener('submit', function (event) {
      if (!ready) {
        event.preventDefault();
      }
    });
  }

  /**
   * Turn the submit buttons on or off, and let the form be sent or not.
   *
   * @param {boolean} enabled
   */
  function allow(enabled) {
    ready = enabled;

    if (!form) {
      return;
    }

    /** @type {(HTMLButtonElement | HTMLInputElement)[]} */
    var buttons = Array.prototype.slice.call(form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]'));

    buttons.forEach(function (button) {
      button.disabled = !enabled;
    });
  }

  /**
   * Put a text in the status line, which screen readers announce.
   *
   * @param {string | undefined} text
   */
  function say(text) {
    if (status) {
      status.textContent = text || '';
    }
  }

  /** Send the form, with its buttons left off so it is not sent twice. */
  function submit() {
    if (!form) {
      return;
    }

    ready = true;

    if (typeof form.requestSubmit === 'function') {
      form.requestSubmit();
    } else {
      form.submit();
    }
  }

  return {
    allow: allow,
    say: say,

    /**
     * The driver filled in its answer: send the form, buttons left off so
     * a second click cannot post the spent token again; or, after a
     * failed try (data-submit="manual"), give the buttons back and wait,
     * so a check that keeps failing (a changed IP address, servers with
     * different keys) does not loop.
     */
    finish: function () {
      if (data.submit === 'manual') {
        allow(true);
        say(data.ready);
      } else {
        say(data.done);
        submit();
      }
    },

    /** The driver could not answer: give the buttons back, so sending the form fetches a new challenge. */
    fail: function () {
      allow(true);
      say(data.failed);
    },

    /**
     * Get a new challenge: go back to the page that was asked for (the
     * form's "return" field, as Shieldon's challenge page has), or load
     * this page again. Only a path on this site is taken from the field,
     * so a page that echoes it unchecked cannot be made to open a
     * javascript: URL or another site.
     */
    refresh: function () {
      /** @type {HTMLInputElement | null} */
      var back = form ? form.querySelector('input[name="return"]') : null;

      (go || navigate)((back && onThisSite(back.value)) || window.location.href);
    },
  };
}

/**
 * The URL `value` leads to, if it is a path on this site; else null. The
 * browser's own parser decides, not a pattern: it drops tabs and line
 * breaks and reads a backslash as a slash, so "/\t/evil.example" is
 * "//evil.example", another site. The parsed URL is what is opened, so
 * what was checked is what is visited.
 *
 * @param {string} value
 * @returns {string | null}
 */
function onThisSite(value) {
  if (value.charAt(0) !== '/') {
    return null;
  }

  try {
    var url = new URL(value, window.location.href);

    return url.origin === window.location.origin ? url.href : null;
  } catch (error) {
    // Not a URL at all, such as a host with a space in it.
    return null;
  }
}

module.exports = { challengeForm: challengeForm, navigate: navigate };
