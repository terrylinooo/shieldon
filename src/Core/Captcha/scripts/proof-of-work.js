/*
 * Shieldon proof-of-work CAPTCHA: the browser side.
 *
 * ProofOfWorkCaptcha publishes a salt, a maximum and challenge =
 * SHA-256(salt + n) for a secret whole number n from 0 to the maximum.
 * This script tries every number from 0 up until one hashes to the
 * challenge, puts it in the form and submits the form. The server checks
 * it with a single hash.
 *
 * Html::script() inlines this file with the page's CSP nonce, after the
 * shared challenge-form.js, and calls module.exports.start(element, lib)
 * with the element just before the <script> and that file's exports,
 * once the page is parsed (the form's button comes after it); see
 * inline.js. No external file, no Web Worker (a blob: worker is often
 * refused by a CSP), no global names.
 *
 * SHA-256 is computed here in plain JavaScript on every page, never with
 * crypto.subtle: crypto.subtle does not exist on plain-HTTP pages, and
 * where it does, its one promise per digest made it about three times
 * slower than this loop in Chromium for inputs this short. One code path
 * also means the same speed on every page.
 *
 * The work runs in batches and gives the browser a turn every time slice,
 * so the page keeps painting and the status stays readable; it yields
 * through a MessageChannel, which hidden tabs do not slow down as they
 * do timers.
 *
 * Written for browsers from 2017 on (async functions, no newer syntax).
 */
'use strict';

/*
 * The numbers tried between two looks at the clock, and how long a slice
 * may run: short while the page is shown, so it keeps painting; longer
 * while it is hidden, with nothing to paint, but still yielding, so the
 * page answers at once when the visitor comes back.
 */
var BATCH = 1000;
var SLICE_MS = 40;
var HIDDEN_SLICE_MS = 1000;

/* The highest maximum a page may ask for: ProofOfWorkCaptcha::MAX_MAX_NUMBER. */
var MAX_LIMIT = 10000000;

var K = [
  0x428a2f98, 0x71374491, 0xb5c0fbcf, 0xe9b5dba5, 0x3956c25b, 0x59f111f1, 0x923f82a4, 0xab1c5ed5,
  0xd807aa98, 0x12835b01, 0x243185be, 0x550c7dc3, 0x72be5d74, 0x80deb1fe, 0x9bdc06a7, 0xc19bf174,
  0xe49b69c1, 0xefbe4786, 0x0fc19dc6, 0x240ca1cc, 0x2de92c6f, 0x4a7484aa, 0x5cb0a9dc, 0x76f988da,
  0x983e5152, 0xa831c66d, 0xb00327c8, 0xbf597fc7, 0xc6e00bf3, 0xd5a79147, 0x06ca6351, 0x14292967,
  0x27b70a85, 0x2e1b2138, 0x4d2c6dfc, 0x53380d13, 0x650a7354, 0x766a0abb, 0x81c2c92e, 0x92722c85,
  0xa2bfe8a1, 0xa81a664b, 0xc24b8b70, 0xc76c51a3, 0xd192e819, 0xd6990624, 0xf40e3585, 0x106aa070,
  0x19a4c116, 0x1e376c08, 0x2748774c, 0x34b0bcb5, 0x391c0cb3, 0x4ed8aa4a, 0x5b9cca4f, 0x682e6ff3,
  0x748f82ee, 0x78a5636f, 0x84c87814, 0x8cc70208, 0x90befffa, 0xa4506ceb, 0xbef9a3f7, 0xc67178f2,
];

/**
 * SHA-256 of a string whose characters are bytes (code points 0 to 255;
 * the salt and the numbers are ASCII), as eight signed 32-bit words.
 *
 * @param {string} bytes
 * @returns {number[]}
 */
function sha256(bytes) {
  var length = bytes.length;
  var size = (((length + 8) >> 6) + 1) * 16;
  /** @type {number[]} */
  var words = new Array(size).fill(0);
  /** @type {number[]} */
  var w = new Array(64).fill(0);
  var h = [0x6a09e667, 0xbb67ae85, 0x3c6ef372, 0xa54ff53a, 0x510e527f, 0x9b05688c, 0x1f83d9ab, 0x5be0cd19];
  var i;

  for (i = 0; i < length; i++) {
    words[i >> 2] |= (bytes.charCodeAt(i) & 0xff) << (24 - (i % 4) * 8);
  }

  words[length >> 2] |= 0x80 << (24 - (length % 4) * 8);
  // The length in bits, as a 64-bit big-endian number.
  words[size - 2] = Math.floor(length / 0x20000000);
  words[size - 1] = (length * 8) | 0;

  for (var block = 0; block < size; block += 16) {
    var a = h[0], b = h[1], c = h[2], d = h[3], e = h[4], f = h[5], g = h[6], k = h[7];

    for (i = 0; i < 64; i++) {
      if (i < 16) {
        w[i] = words[block + i];
      } else {
        var x = w[i - 15], y = w[i - 2];
        w[i] = ((((x >>> 7) | (x << 25)) ^ ((x >>> 18) | (x << 14)) ^ (x >>> 3))
          + w[i - 7]
          + (((y >>> 17) | (y << 15)) ^ ((y >>> 19) | (y << 13)) ^ (y >>> 10))
          + w[i - 16]) | 0;
      }

      var t1 = (k
        + (((e >>> 6) | (e << 26)) ^ ((e >>> 11) | (e << 21)) ^ ((e >>> 25) | (e << 7)))
        + ((e & f) ^ (~e & g))
        + K[i]
        + w[i]) | 0;
      var t2 = ((((a >>> 2) | (a << 30)) ^ ((a >>> 13) | (a << 19)) ^ ((a >>> 22) | (a << 10)))
        + ((a & b) ^ (a & c) ^ (b & c))) | 0;

      k = g; g = f; f = e; e = (d + t1) | 0; d = c; c = b; b = a; a = (t1 + t2) | 0;
    }

    h = [(h[0] + a) | 0, (h[1] + b) | 0, (h[2] + c) | 0, (h[3] + d) | 0,
      (h[4] + e) | 0, (h[5] + f) | 0, (h[6] + g) | 0, (h[7] + k) | 0];
  }

  return h;
}

/**
 * @param {number[]} words
 * @returns {string}
 */
function toHex(words) {
  return words.map(function (word) {
    return ('0000000' + (word >>> 0).toString(16)).slice(-8);
  }).join('');
}

/**
 * The eight words of a 64-digit lower-case hexadecimal digest, or null.
 *
 * @param {string} hex
 * @returns {number[] | null}
 */
function fromHex(hex) {
  if (!/^[0-9a-f]{64}$/.test(hex)) {
    return null;
  }

  var words = [];

  for (var i = 0; i < 64; i += 8) {
    words.push(parseInt(hex.slice(i, i + 8), 16) | 0);
  }

  return words;
}

/**
 * The first n from `from` to `to` whose salt + n hashes to `target`.
 *
 * @param {string} salt
 * @param {number} from
 * @param {number} to
 * @param {number[]} target
 * @returns {number} The number found, or -1.
 */
function find(salt, from, to, target) {
  for (var n = from; n <= to; n++) {
    var h = sha256(salt + n);

    if (h[0] === target[0] && h[1] === target[1] && h[2] === target[2] && h[3] === target[3]
      && h[4] === target[4] && h[5] === target[5] && h[6] === target[6] && h[7] === target[7]) {
      return n;
    }
  }

  return -1;
}

/**
 * Let the browser handle input and paint before the next slice. A
 * message on a MessageChannel is a task of its own, like a timer, but
 * browsers do not slow it down in hidden tabs, where timers can wait a
 * second or a minute; setTimeout is only for browsers without it.
 *
 * @returns {Promise<void>}
 */
function pause() {
  return new Promise(function (resolve) {
    if (typeof MessageChannel !== 'function') {
      setTimeout(resolve, 0);

      return;
    }

    var channel = new MessageChannel();
    channel.port1.onmessage = function () {
      channel.port1.close();
      resolve();
    };
    channel.port2.postMessage(null);
  });
}

/**
 * Find n from 0 to max whose SHA-256(salt + n) is the challenge.
 *
 * @param {string} salt
 * @param {string} challenge 64 lower-case hexadecimal digits.
 * @param {number} max
 * @returns {Promise<number>} The number, or -1 when the values are malformed or no number fits.
 */
async function solve(salt, challenge, max) {
  var target = fromHex(challenge);

  if (target === null || !/^[0-9a-f]{1,64}$/.test(salt) || !(max >= 0 && max <= MAX_LIMIT && max % 1 === 0)) {
    return -1;
  }

  var slice = Date.now();

  for (var from = 0; from <= max; from += BATCH) {
    var found = find(salt, from, Math.min(from + BATCH - 1, max), target);

    if (found !== -1) {
      return found;
    }

    if (Date.now() - slice >= (document.hidden ? HIDDEN_SLICE_MS : SLICE_MS)) {
      await pause();
      slice = Date.now();
    }
  }

  return -1;
}

/**
 * Solve the challenge of `container` (the driver's <div>) and submit its
 * form. The form's submit buttons stay off while it works and while the
 * form is sent, so a second click cannot post the spent token again. The
 * status element says what is happening.
 *
 * With data-submit="manual" (the page shown after a failed try) the form
 * is not sent: the buttons come back and the visitor sends it, so a
 * check that keeps failing (a changed IP address, servers with different
 * keys) does not loop. When no number fits (a page altered on the way),
 * the buttons come back too, so that sending the form fetches a new
 * challenge.
 *
 * @param {Element | null} container
 * @param {{ challengeForm: typeof import('./challenge-form.js').challengeForm }} lib The exports of challenge-form.js.
 * @returns {Promise<number>} The number found, or -1.
 */
function start(container, lib) {
  if (!(container instanceof HTMLElement) || !container.classList.contains('shieldon-pow-captcha')) {
    return Promise.resolve(-1);
  }

  var data = container.dataset;
  var form = lib.challengeForm(container);
  var status = container.querySelector('.shieldon-pow-status');
  /** @type {HTMLInputElement | null} */
  var answer = container.querySelector('input[name="shieldon_pow"]');

  /** @param {string | undefined} text */
  function say(text) {
    if (status) {
      status.textContent = text || '';
    }
  }

  form.allow(false);
  // Replaces the server's "a script should run here" text, so screen
  // readers announce the change.
  say(data.working);

  return solve(data.salt || '', data.challenge || '', Number(data.max)).then(function (found) {
    if (found === -1 || !answer) {
      form.allow(true);
      say(data.failed);

      return -1;
    }

    answer.value = String(found);

    if (data.submit === 'manual') {
      form.allow(true);
      say(data.ready);
    } else {
      say(data.done);
      form.submit();
    }

    return found;
  });
}

module.exports = { MAX_LIMIT: MAX_LIMIT, sha256: sha256, toHex: toHex, fromHex: fromHex, find: find, solve: solve, start: start };
