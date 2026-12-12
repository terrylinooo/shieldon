/*
 * Shieldon slider CAPTCHA: the browser side.
 *
 * SliderCaptcha renders a picture with a gap, the piece as an image
 * column as high as the picture, and a track with a handle. Dragging the
 * handle (mouse, touch or pen, through pointer events) slides the piece;
 * letting go puts the piece's x, the time taken and the drag's trail in
 * the form and finishes through the shared lib: the handle locks, the
 * status says the answer is being sent, and after a moment, long enough
 * to see the piece in place, the form is sent; after a failed try
 * (data-submit="manual") it waits for the button, and the piece can
 * still be moved until then. Nothing looks like success before the
 * server has checked the answer: only the server knows where the gap is.
 *
 * The arrow keys move the handle too (Shift for ten pixels, Home and
 * End): each move fills in the answer and turns the form's button on, so
 * a keyboard user can Tab to it, or press Enter on the handle. A keyboard
 * answer sends "keyboard" as its trail.
 *
 * Positions are in the picture's pixels whatever size the page shows it
 * at: a pointer's movement is scaled by the rail's width on screen.
 * The trail is "t,x,y" points joined by ";": milliseconds since the drag
 * began, the piece's x, and how far the pointer drifted up or down.
 *
 * The container's data-state (idle, dragging, placed, sending, error)
 * drives the styles. Html::script() inlines this file after challenge-form.js; see
 * inline.js.
 */
'use strict';

/* At most one trail point every SAMPLE_MS, and no more than MAX_POINTS (the server takes 300). */
var SAMPLE_MS = 16;
var MAX_POINTS = 200;

/* How long the piece shows in place before the form is sent, and the error state before the handle is back. */
var SEND_MS = 400;
var ERROR_MS = 600;

/**
 * @param {number} value
 * @param {number} max
 * @returns {number}
 */
function clamp(value, max) {
  return Math.max(0, Math.min(max, value));
}

/**
 * @param {number[][]} trail
 * @returns {string}
 */
function serialize(trail) {
  return trail.map(function (point) {
    return point.join(',');
  }).join(';');
}

/**
 * Make the puzzle in `container` (the driver's <div>) work. The track
 * and refresh button, hidden until now, are shown, and the form's submit
 * buttons are turned off until the piece is placed.
 *
 * @param {Element | null} container
 * @param {typeof import('./challenge-form.js')} lib The exports of challenge-form.js.
 * @returns {boolean} Whether the puzzle was found and started.
 */
function start(container, lib) {
  if (!(container instanceof HTMLElement) || !container.classList.contains('shieldon-slider-captcha')) {
    return false;
  }

  /** @param {string} selector */
  function find(selector) {
    return /** @type {HTMLElement | null} */ (container.querySelector(selector));
  }

  var data = container.dataset;
  var max = Number(data.max);
  var picture = find('.shieldon-slider-picture');
  var piece = find('.shieldon-slider-piece');
  var track = find('.shieldon-slider-track');
  var rail = find('.shieldon-slider-rail');
  var fill = find('.shieldon-slider-fill');
  var handle = find('.shieldon-slider-handle');
  var refresh = find('.shieldon-slider-refresh');
  var answer = /** @type {HTMLInputElement | null} */ (find('input[name="shieldon_slider"]'));
  var duration = /** @type {HTMLInputElement | null} */ (find('input[name="shieldon_slider_duration"]'));
  var trailField = /** @type {HTMLInputElement | null} */ (find('input[name="shieldon_slider_trail"]'));
  var width = picture ? Number(picture.getAttribute('width')) : 0;

  if (!picture || !piece || !track || !rail || !handle || !answer || !duration || !trailField || !(max > 0) || !(width > max)) {
    return false;
  }

  var manual = data.submit === 'manual';
  var form = lib.challengeForm(container);
  var element = container.closest('form');
  var value = 0;
  var drift = 0;
  var began = 0;
  var keyboard = false;
  // Set once the form is on its way: nothing moves after that.
  var done = false;
  /** @type {number[][]} */
  var trail = [];
  /** @type {{ x: number, y: number, from: number, scale: number } | null} */
  var drag = null;

  /** @param {string} state idle, dragging, placed (waiting for the button), sending or error, for the styles. */
  function become(state) {
    container.dataset.state = state;
  }

  /** @param {number} next The piece's x in the picture's pixels. */
  function place(next) {
    value = clamp(next, max);
    var share = value / max * 100;
    /** @type {HTMLElement} */ (piece).style.left = (value / width * 100) + '%';
    /** @type {HTMLElement} */ (handle).style.left = share + '%';
    /** @type {HTMLElement} */ (handle).setAttribute('aria-valuenow', String(Math.round(value)));

    if (fill) {
      // The styles pad it by the handle's width, so it reaches under the handle.
      fill.style.width = share + '%';
    }
  }

  /** @param {boolean} always Record even if the last point is recent or the trail is full. */
  function record(always) {
    var time = Date.now() - began;
    var last = trail[trail.length - 1];

    if (!always && (trail.length >= MAX_POINTS || (last && time - last[0] < SAMPLE_MS))) {
      return;
    }

    trail.push([time, Math.round(value), Math.round(drift)]);
  }

  function fillIn() {
    /** @type {HTMLInputElement} */ (answer).value = String(Math.round(value));
    /** @type {HTMLInputElement} */ (duration).value = String(Date.now() - began);
    /** @type {HTMLInputElement} */ (trailField).value = keyboard ? 'keyboard' : serialize(trail);
  }

  function clear() {
    /** @type {HTMLInputElement} */ (answer).value = '';
    /** @type {HTMLInputElement} */ (duration).value = '';
    /** @type {HTMLInputElement} */ (trailField).value = '';
  }

  /** Put the answer in the form and finish, unless the piece never left the start. */
  function release() {
    if (Math.round(value) === 0) {
      clear();
      form.allow(false);
      become('idle');

      return;
    }

    fillIn();

    if (manual) {
      become('placed');
      // The visitor sends it, and may move the piece again until then.
      form.finish();

      return;
    }

    done = true;
    become('sending');
    form.say(data.done);
    /** @type {HTMLElement} */ (handle).setAttribute('aria-disabled', 'true');
    // Off until finish() sends it, so a click meanwhile cannot send it twice.
    form.allow(false);
    setTimeout(form.finish, SEND_MS);
  }

  // The widest the puzzle gets is the picture's own size. Dragging must
  // not scroll the page or select text, whether or not the stylesheet
  // came through (styles set here are not subject to a CSP).
  container.style.maxWidth = width + 'px';
  container.style.userSelect = 'none';
  track.style.touchAction = 'none';
  handle.style.touchAction = 'none';
  track.hidden = false;

  if (refresh) {
    refresh.hidden = false;
    refresh.addEventListener('click', function () {
      form.refresh();
    });
  }

  handle.addEventListener('pointerdown', function (event) {
    // The main button only: a right click opens the menu.
    if (done || event.button !== 0) {
      return;
    }

    event.preventDefault();

    try {
      // Keeps the pointer's events coming when it leaves the window; the
      // document's listeners below follow it anyway.
      handle.setPointerCapture(event.pointerId);
    } catch (error) {
      // A pointer that is no longer down, or a synthetic one.
    }

    // Each drag starts its own trail and answer; a keyboard answer ends.
    began = Date.now();
    keyboard = false;
    trail = [];
    drift = 0;
    clear();
    form.allow(false);
    form.say('');
    drag = { x: event.clientX, y: event.clientY, from: value, scale: max / (rail.getBoundingClientRect().width || max) };
    record(true);
    become('dragging');
  });

  // On the document, so a fast drag that leaves the handle still moves it.
  var page = container.ownerDocument;

  page.addEventListener('pointermove', function (event) {
    if (!drag) {
      return;
    }

    place(drag.from + (event.clientX - drag.x) * drag.scale);
    // Kept within the four digits the server reads.
    drift = Math.max(-999, Math.min(999, (event.clientY - drag.y) * drag.scale));
    record(false);
  });

  page.addEventListener('pointerup', function (event) {
    if (!drag) {
      return;
    }

    place(drag.from + (event.clientX - drag.x) * drag.scale);
    drag = null;
    record(true);
    release();
  });

  // A system gesture, an incoming call or a rotation took the pointer:
  // not the visitor's answer, so the piece goes back and nothing is spent.
  page.addEventListener('pointercancel', function () {
    if (!drag) {
      return;
    }

    drag = null;
    trail = [];
    place(0);
    become('error');
    setTimeout(function () {
      if (container.dataset.state === 'error') {
        become('idle');
      }
    }, ERROR_MS);
  });

  handle.addEventListener('keydown', function (event) {
    if (done || drag) {
      return;
    }

    if (event.key === 'Enter') {
      event.preventDefault();

      if (keyboard) {
        release();
      }

      return;
    }

    var step = event.shiftKey ? 10 : 1;
    /** @type {Record<string, number>} */
    var moves = { ArrowRight: value + step, ArrowUp: value + step, ArrowLeft: value - step, ArrowDown: value - step, Home: 0, End: max };

    if (!Object.prototype.hasOwnProperty.call(moves, event.key)) {
      return;
    }

    event.preventDefault();

    if (!keyboard) {
      keyboard = true;
      began = Date.now();
    }

    place(moves[event.key]);

    // Each move is an answer the button may send.
    if (Math.round(value) === 0) {
      clear();
      form.allow(false);
      become('idle');
    } else {
      fillIn();
      form.allow(true);
      become('dragging');
    }
  });

  // The keyboard's instructions, read out when the handle gets focus.
  handle.addEventListener('focus', function () {
    if (!done) {
      form.say(data.hint);
    }
  });

  if (element) {
    // A keyboard answer sent with the button: the time runs until now.
    element.addEventListener('submit', function (event) {
      if (keyboard && !done && !event.defaultPrevented) {
        done = true;
        /** @type {HTMLInputElement} */ (duration).value = String(Date.now() - began);
      }
    });
  }

  become('idle');
  form.allow(false);
  // Replaces the server's "a script should run here" text; the track
  // shows what to do.
  form.say('');

  return true;
}

module.exports = { clamp: clamp, serialize: serialize, start: start, SEND_MS: SEND_MS, ERROR_MS: ERROR_MS };
