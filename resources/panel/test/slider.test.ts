// The browser script of the slider CAPTCHA (src/Core/Captcha), which
// SliderCaptcha inlines in the challenge page. It ships with the PHP
// package, not the panel; its tests run here for jsdom and coverage.
import { JSDOM } from 'jsdom';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { challengeForm, navigate } from '../../../src/Core/Captcha/scripts/challenge-form.js';
import { clamp, ERROR_MS, SEND_MS, serialize, start as startDriver } from '../../../src/Core/Captcha/scripts/slider.js';

const CAPTCHA = resolve(import.meta.dirname, '../../../src/Core/Captcha');
const read = (file: string): string => readFileSync(`${CAPTCHA}/scripts/${file}`, 'utf8');

// A form SliderCaptcha rendered, its <script> left empty
// (tests/Core/Captcha/SliderCaptchaTest.php keeps it in step with the PHP
// side, and checks that the driver takes x = 244 for it). 320 pixels
// wide, a piece column of 68: the handle goes from 0 to 252.
const fixture = readFileSync(resolve(import.meta.dirname, 'fixtures/slider-form.html'), 'utf8').trim();
const MAX = 252;
const HINT = 'Drag the slider, or move it with the arrow keys and press Enter, to fit the piece into the gap.';

/** Where navigation went: jsdom cannot navigate, so the tests pass their own. */
let visited: string[] = [];

/** start() with the shared code, as inline.js calls it. */
function start(container: Element | null): boolean {
  return startDriver(container, {
    challengeForm: (element: HTMLElement) => challengeForm(element, (url: string) => visited.push(url)),
    navigate,
  });
}

/** The <script> Html::script() renders: inline.js with its two markers replaced. */
function inlined(): string {
  const source = read('inline.js')
    .replace('/* shieldon:lib */', () => read('challenge-form.js'))
    .replace('/* shieldon:driver */', () => read('slider.js'));

  return `<script>${source}</script>`;
}

/** The challenge page's form around the driver's markup, attached to the document. */
function page(markup: string = fixture, extra = '<input type="hidden" name="return" value="/protected">'): HTMLFormElement {
  document.body.innerHTML = `<form method="post" action="/shieldon/challenge">${extra}${markup}<button type="submit">Continue</button></form>`;

  return document.querySelector('form') as HTMLFormElement;
}

function container(): HTMLElement {
  return document.querySelector('.shieldon-slider-captcha') as HTMLElement;
}

function handle(): HTMLElement {
  return document.querySelector('.shieldon-slider-handle') as HTMLElement;
}

function state(): string | undefined {
  return container().dataset.state;
}

function field(name: string): string {
  return (document.querySelector(`input[name="${name}"]`) as HTMLInputElement).value;
}

function fields(): string[] {
  return ['shieldon_slider', 'shieldon_slider_duration', 'shieldon_slider_trail'].map(field);
}

function status(): string | null {
  return document.querySelector('[role="status"]')?.textContent ?? null;
}

function button(form: HTMLFormElement): HTMLButtonElement {
  return form.querySelector('button[type="submit"]') as HTMLButtonElement;
}

/** Record each submission instead of navigating. Listen after start(), so the script's own listener has run. */
function submissions(form: HTMLFormElement): { blocked: boolean; buttonOff: boolean; duration: string }[] {
  const sent: { blocked: boolean; buttonOff: boolean; duration: string }[] = [];
  form.addEventListener('submit', (event) => {
    sent.push({ blocked: event.defaultPrevented, buttonOff: button(form).disabled, duration: field('shieldon_slider_duration') });
  });

  return sent;
}

/** The rail as wide on screen as `width` CSS pixels. */
function railWidth(width: number): void {
  const rail = document.querySelector('.shieldon-slider-rail') as HTMLElement;
  rail.getBoundingClientRect = () => ({ width }) as DOMRect;
}

let now = 1_000;

function pointer(target: EventTarget, type: string, x: number, y = 20, init: PointerEventInit = {}): PointerEvent {
  const event = new PointerEvent(type, { bubbles: true, cancelable: true, clientX: x, clientY: y, pointerId: 1, button: 0, ...init });
  target.dispatchEvent(event);

  return event;
}

/** A drag from screen x 10 to 10 + `distance`, a point every 20 ms, drifting a little. */
function drag(distance: number, steps = 10): void {
  pointer(handle(), 'pointerdown', 10);

  for (let i = 1; i <= steps; i++) {
    now += 20;
    pointer(document, 'pointermove', 10 + (distance * i) / steps, 20 + (i % 3));
  }

  now += 20;
  pointer(document, 'pointerup', 10 + distance, 21);
}

function key(name: string, init: KeyboardEventInit = {}): KeyboardEvent {
  const event = new KeyboardEvent('keydown', { key: name, bubbles: true, cancelable: true, ...init });
  handle().dispatchEvent(event);

  return event;
}

/** jsdom cannot send a form: stop it once the form's own listeners have seen the submission. */
function stopSubmit(event: Event): void {
  event.preventDefault();
}

beforeEach(() => {
  now = 1_000;
  visited = [];
  vi.useFakeTimers({ toFake: ['setTimeout'] });
  vi.spyOn(Date, 'now').mockImplementation(() => now);
  document.addEventListener('submit', stopSubmit);
});

afterEach(() => {
  vi.useRealTimers();
  vi.restoreAllMocks();
  document.removeEventListener('submit', stopSubmit);
  document.body.innerHTML = '';
});

describe('helpers', () => {
  it('keeps a position on the track', () => {
    expect([clamp(-3, MAX), clamp(100, MAX), clamp(300, MAX)]).toEqual([0, 100, MAX]);
  });

  it('writes a trail as the server reads it', () => {
    expect(serialize([[0, 0, 0], [16, 4, -1]])).toBe('0,0,0;16,4,-1');
  });
});

describe('start', () => {
  it('shows the controls, keeps touch from scrolling without the stylesheet, and turns the buttons off', () => {
    const form = page();

    expect(start(container())).toBe(true);
    expect((document.querySelector('.shieldon-slider-track') as HTMLElement).hidden).toBe(false);
    expect((document.querySelector('.shieldon-slider-refresh') as HTMLElement).hidden).toBe(false);
    expect(container().style.maxWidth).toBe('320px');
    expect(container().style.userSelect).toBe('none');
    expect((document.querySelector('.shieldon-slider-track') as HTMLElement).style.touchAction).toBe('none');
    expect(handle().style.touchAction).toBe('none');
    expect(state()).toBe('idle');
    expect(button(form).disabled).toBe(true);
    // The server's "a script should run here" text is gone; the track says what to do.
    expect(status()).toBe('');
  });

  it('moves the piece with a drag, says it is sending, never that it passed, then sends the form with the button off', () => {
    const form = page();
    start(container());
    const sent = submissions(form);

    drag(112);

    expect(field('shieldon_slider')).toBe('112');
    expect(field('shieldon_slider_duration')).toBe('220');
    const trail = field('shieldon_slider_trail').split(';').map((point) => point.split(',').map(Number));
    expect(trail[0]).toEqual([0, 0, 0]);
    expect(trail.at(-1)).toEqual([220, 112, 1]);
    expect(trail).toHaveLength(12);
    expect((document.querySelector('.shieldon-slider-piece') as HTMLElement).style.left).toBe('35%');
    expect(parseFloat(handle().style.left)).toBeCloseTo((112 / MAX) * 100, 3);
    expect(parseFloat((document.querySelector('.shieldon-slider-fill') as HTMLElement).style.width)).toBeCloseTo((112 / MAX) * 100, 3);
    expect(handle().getAttribute('aria-valuenow')).toBe('112');
    expect(handle().getAttribute('aria-disabled')).toBe('true');
    // Neutral: only the server knows whether the piece fits.
    expect(state()).toBe('sending');
    expect(status()).toBe('Sending your answer…');
    // A moment with the piece in place first.
    expect(sent).toEqual([]);
    expect(button(form).disabled).toBe(true);

    vi.advanceTimersByTime(SEND_MS);

    expect(status()).toBe('Sending your answer…');
    expect(sent).toEqual([{ blocked: false, buttonOff: true, duration: '220' }]);
  });

  it('turns screen pixels into the picture\'s when the puzzle is shown smaller', () => {
    page();
    start(container());
    // Half size: the rail is 126 pixels wide on screen for 252 positions.
    railWidth(126);

    drag(56);

    expect(field('shieldon_slider')).toBe('112');
    expect(field('shieldon_slider_trail').split(';').at(-1)).toBe('220,112,2');
  });

  it('keeps the piece on the track', () => {
    page();
    start(container());

    drag(1000);

    expect(field('shieldon_slider')).toBe(String(MAX));
  });

  it('keeps the drift within what the server reads', () => {
    page();
    start(container());

    pointer(handle(), 'pointerdown', 10);
    now += 100;
    pointer(document, 'pointermove', 60, 5000);
    now += 100;
    pointer(document, 'pointermove', 80, -5000);
    pointer(document, 'pointerup', 80, -5000);

    expect(field('shieldon_slider_trail')).toBe('0,0,0;100,50,999;200,70,-999;200,70,-999');
  });

  it('goes back to waiting when the piece is let go at the start', () => {
    const form = page();
    start(container());
    const sent = submissions(form);

    pointer(handle(), 'pointerdown', 10);
    pointer(document, 'pointermove', 40);
    pointer(document, 'pointerup', -40);

    expect(fields()).toEqual(['', '', '']);
    expect(state()).toBe('idle');
    vi.runAllTimers();
    expect(sent).toEqual([]);
    // A second drag starts over.
    drag(30);
    expect(field('shieldon_slider')).toBe('30');
    expect(field('shieldon_slider_trail').split(';')[0]).toBe('0,0,0');
  });

  it('records a point every 16 ms at most, and no more than 200', () => {
    page();
    start(container());

    pointer(handle(), 'pointerdown', 10);
    now += 5;
    pointer(document, 'pointermove', 12);

    for (let i = 0; i < 400; i++) {
      now += 16;
      pointer(document, 'pointermove', 12 + (i % 200));
    }

    now += 16;
    pointer(document, 'pointerup', 150);

    const trail = field('shieldon_slider_trail').split(';');
    // 200 kept while dragging, and the point where it was let go.
    expect(trail).toHaveLength(201);
    expect(trail[1]).toBe('21,2,0');
    expect(trail.at(-1)).toBe(`${5 + 401 * 16},140,0`);
  });

  it('puts the piece back without sending anything when the pointer is cancelled', () => {
    const form = page();
    start(container());
    const sent = submissions(form);

    pointer(handle(), 'pointerdown', 10);
    now += 400;
    pointer(document, 'pointermove', 60);
    pointer(document, 'pointercancel', 60);

    expect(handle().getAttribute('aria-valuenow')).toBe('0');
    expect(fields()).toEqual(['', '', '']);
    expect(state()).toBe('error');
    vi.advanceTimersByTime(ERROR_MS);
    expect(state()).toBe('idle');
    expect(sent).toEqual([]);
    expect(button(form).disabled).toBe(true);
    // Nothing happens on a cancel without a drag.
    pointer(document, 'pointercancel', 60);
    expect(state()).toBe('idle');
  });

  it('leaves a drag begun during the error state alone', () => {
    page();
    start(container());

    pointer(handle(), 'pointerdown', 10);
    pointer(document, 'pointercancel', 60);
    pointer(handle(), 'pointerdown', 10);
    vi.advanceTimersByTime(ERROR_MS);

    expect(state()).toBe('dragging');
    pointer(document, 'pointerup', 10);
  });

  it('captures the pointer when the browser lets it', () => {
    page();
    start(container());
    const capture = vi.fn();
    handle().setPointerCapture = capture;

    pointer(handle(), 'pointerdown', 10, 20, { pointerId: 7 });

    expect(capture).toHaveBeenCalledWith(7);
  });

  it('ignores other buttons, moves without a drag, and everything once the form is on its way', () => {
    page();
    start(container());

    expect(pointer(handle(), 'pointerdown', 10, 20, { button: 2 }).defaultPrevented).toBe(false);
    pointer(document, 'pointermove', 80);
    pointer(document, 'pointerup', 80);
    expect(handle().getAttribute('aria-valuenow')).toBe('0');

    drag(40);
    expect(pointer(handle(), 'pointerdown', 10).defaultPrevented).toBe(false);
    expect(key('ArrowRight').defaultPrevented).toBe(false);
    expect(field('shieldon_slider')).toBe('40');
  });

  it('lets the piece be moved again after a failed try, until the button is pressed', () => {
    const form = page(fixture.replace('data-submit="auto"', 'data-submit="manual"'));
    start(container());
    const sent = submissions(form);

    drag(112);

    expect(state()).toBe('placed');
    expect(button(form).disabled).toBe(false);
    expect(status()).toBe('Press the button to send your answer.');
    vi.runAllTimers();
    expect(sent).toEqual([]);

    // Another try: off while dragging, the status cleared, on again after.
    pointer(handle(), 'pointerdown', 10);
    expect(button(form).disabled).toBe(true);
    expect(fields()).toEqual(['', '', '']);
    expect(status()).toBe('');
    now += 300;
    pointer(document, 'pointermove', 40);
    now += 300;
    pointer(document, 'pointerup', 50);

    expect(field('shieldon_slider')).toBe('152');
    expect(button(form).disabled).toBe(false);
    form.requestSubmit();
    expect(sent).toEqual([{ blocked: false, buttonOff: false, duration: '600' }]);
  });

  it('falls back to submit() in browsers without requestSubmit()', () => {
    const form = page();
    start(container());
    const submit = vi.fn();
    Object.defineProperty(form, 'requestSubmit', { value: undefined });
    form.submit = submit;

    drag(80);
    vi.advanceTimersByTime(SEND_MS);

    expect(submit).toHaveBeenCalledOnce();
  });
});

describe('the keyboard', () => {
  it('moves the piece a pixel per arrow key, ten with Shift, to either end with Home and End', () => {
    page();
    start(container());

    expect(key('ArrowRight').defaultPrevented).toBe(true);
    key('ArrowUp');
    key('ArrowRight', { shiftKey: true });
    expect(handle().getAttribute('aria-valuenow')).toBe('12');
    key('ArrowLeft');
    key('ArrowDown', { shiftKey: true });
    expect(handle().getAttribute('aria-valuenow')).toBe('1');
    key('End');
    expect(handle().getAttribute('aria-valuenow')).toBe(String(MAX));
    key('Home');
    key('ArrowLeft');
    expect(handle().getAttribute('aria-valuenow')).toBe('0');
  });

  it('fills in the answer and turns the button on after each move, off again at the start', () => {
    const form = page();
    start(container());

    key('ArrowRight', { shiftKey: true });
    now += 700;
    key('ArrowRight', { shiftKey: true });

    expect(fields()).toEqual(['20', '700', 'keyboard']);
    expect(button(form).disabled).toBe(false);
    expect(state()).toBe('dragging');

    key('Home');

    expect(fields()).toEqual(['', '', '']);
    expect(button(form).disabled).toBe(true);
    expect(state()).toBe('idle');
  });

  it('sends with the button, timing the answer until then', () => {
    const form = page();
    start(container());
    const sent = submissions(form);

    for (let i = 0; i < 11; i++) {
      key('ArrowRight', { shiftKey: true });
    }

    now += 2500;
    button(form).click();

    expect(sent).toEqual([{ blocked: false, buttonOff: false, duration: '2500' }]);
    expect(field('shieldon_slider')).toBe('110');
    // On its way: the handle no longer moves.
    expect(key('ArrowRight').defaultPrevented).toBe(false);
  });

  it('sends with Enter on the handle, after the moment of success', () => {
    const form = page();
    start(container());
    const sent = submissions(form);

    key('End');
    now += 1500;
    expect(key('Enter').defaultPrevented).toBe(true);

    expect(fields()).toEqual([String(MAX), '1500', 'keyboard']);
    expect(state()).toBe('sending');
    // Off during the moment, so a click cannot send it twice.
    expect(button(form).disabled).toBe(true);
    vi.advanceTimersByTime(SEND_MS);
    expect(sent).toEqual([{ blocked: false, buttonOff: true, duration: '1500' }]);
  });

  it('leaves other keys alone, and Enter before the piece moved', () => {
    const form = page();
    start(container());
    const sent = submissions(form);

    expect(key('Tab').defaultPrevented).toBe(false);
    expect(key('Enter').defaultPrevented).toBe(true);
    key('ArrowRight');
    key('ArrowLeft');
    key('Enter');
    vi.runAllTimers();

    expect(sent).toEqual([]);
    expect(state()).toBe('idle');
  });

  it('ignores keys while dragging, and a drag ends a keyboard answer', () => {
    page();
    start(container());

    key('ArrowRight', { shiftKey: true });
    pointer(handle(), 'pointerdown', 10);
    expect(key('ArrowRight').defaultPrevented).toBe(false);
    now += 300;
    pointer(document, 'pointermove', 30);
    now += 300;
    pointer(document, 'pointerup', 40);

    // From 10, where the keys left it, 30 pixels on.
    expect(field('shieldon_slider')).toBe('40');
    expect(field('shieldon_slider_trail')).toBe('0,10,0;300,30,0;600,40,0');
  });

  it('reads out the keyboard\'s instructions when the handle gets focus, until the form is on its way', () => {
    page();
    start(container());

    handle().focus();
    expect(status()).toBe(HINT);

    handle().blur();
    drag(40);
    handle().focus();
    expect(status()).toBe('Sending your answer…');
    vi.advanceTimersByTime(SEND_MS);
    handle().blur();
    handle().focus();
    expect(status()).toBe('Sending your answer…');
  });

  it('does not touch the duration of a pointer answer sent with the button', () => {
    const form = page(fixture.replace('data-submit="auto"', 'data-submit="manual"'));
    start(container());
    const sent = submissions(form);

    drag(60);
    now += 5000;
    form.requestSubmit();

    expect(sent).toEqual([{ blocked: false, buttonOff: false, duration: '220' }]);
  });

  it('keeps arrow keys and dragging left-to-right on a right-to-left page', () => {
    document.documentElement.dir = 'rtl';
    try {
      const form = page();
      start(container());
      const sent = submissions(form);

      expect(document.querySelector('.shieldon-slider-panel')?.getAttribute('dir')).toBe('ltr');
      expect(document.querySelector('.shieldon-slider-track')?.getAttribute('dir')).toBe('ltr');
      expect(document.querySelector('.shieldon-slider-label')?.getAttribute('dir')).toBe('auto');

      key('ArrowRight', { shiftKey: true });
      key('ArrowRight', { shiftKey: true });
      key('ArrowLeft');
      expect(field('shieldon_slider')).toBe('19');

      key('Enter');
      vi.advanceTimersByTime(SEND_MS);
      expect(sent).toHaveLength(1);
    } finally {
      document.documentElement.dir = '';
    }
  });
});

describe('refresh', () => {
  it('goes back to the page that was asked for', () => {
    page();
    start(container());

    (document.querySelector('.shieldon-slider-refresh') as HTMLButtonElement).click();

    // As the browser parsed it: what was checked is what is opened.
    expect(visited).toEqual([new URL('/protected', window.location.href).href]);
  });

  it('loads this page again without a return field, or with one that is not a path on this site', () => {
    const values = [
      'javascript:alert(1)',
      '//elsewhere.example',
      '/\\elsewhere.example',
      '/\\/elsewhere.example',
      'https://elsewhere.example/',
      // The URL parser drops tabs and line breaks: these are "//elsewhere.example".
      '/\t/elsewhere.example',
      '/\n/elsewhere.example',
      '/\r\n/elsewhere.example',
      '\t//elsewhere.example',
      // Not a URL: a host with a space in it.
      '//else where.example',
    ];

    // No return field.
    page(fixture, '');
    start(container());
    (document.querySelector('.shieldon-slider-refresh') as HTMLButtonElement).click();

    for (const value of values) {
      // Set through the DOM, so the HTML parser does not touch the characters.
      page(fixture, '<input type="hidden" name="return">');
      (document.querySelector('input[name="return"]') as HTMLInputElement).value = value;
      start(container());

      (document.querySelector('.shieldon-slider-refresh') as HTMLButtonElement).click();
    }

    expect(visited).toEqual(Array(values.length + 1).fill(window.location.href));
  });

  it('takes a path on this site with the characters the parser drops', () => {
    page(fixture, '<input type="hidden" name="return">');
    (document.querySelector('input[name="return"]') as HTMLInputElement).value = '/pro\ttected?a=1';
    start(container());

    (document.querySelector('.shieldon-slider-refresh') as HTMLButtonElement).click();

    expect(visited).toEqual([new URL('/protected?a=1', window.location.href).href]);
  });

  it('works without a refresh button or a progress fill', () => {
    page(fixture.replace(/<button type="button" class="shieldon-slider-refresh"[^>]*>.*?<\/button>/, '').replace('<div class="shieldon-slider-fill"></div>', ''));

    expect(start(container())).toBe(true);
    drag(30);
    expect(field('shieldon_slider')).toBe('30');
  });
});

describe('what start() refuses', () => {
  it('ignores an element that is not the driver\'s', () => {
    document.body.innerHTML = '<div class="other"></div>';

    expect(start(null)).toBe(false);
    expect(start(document.querySelector('.other'))).toBe(false);
  });

  it('gives up when a part of the puzzle is missing or its sizes do not add up', () => {
    const broken = [
      fixture.replace('class="shieldon-slider-picture"', 'class="gone"'),
      fixture.replace('class="shieldon-slider-handle"', 'class="gone"'),
      fixture.replace('name="shieldon_slider_trail"', 'name="gone"'),
      fixture.replace('data-max="252"', 'data-max="x"'),
      fixture.replace('data-max="252"', 'data-max="320"'),
      fixture.replace(/class="shieldon-slider-picture"[^>]*>/, 'class="shieldon-slider-picture">'),
      // The miss limit's page: only the status line.
      '<div class="shieldon-slider-captcha" data-locked="true"><p class="shieldon-slider-status" role="status">Too many wrong tries.</p></div>',
    ];

    for (const markup of broken) {
      const form = page(markup);

      expect(start(container())).toBe(false);
      expect(button(form).disabled).toBe(false);
    }
  });

  it('works outside a form', () => {
    document.body.innerHTML = fixture;

    expect(start(container())).toBe(true);
    key('ArrowRight');
    expect(field('shieldon_slider')).toBe('1');
  });
});

describe('inlined by Html::script()', () => {
  it('waits for the page to be parsed, so the button after it is turned off too', async () => {
    const html = `<!DOCTYPE html><body><form method="post" action="/shieldon/challenge">
      ${fixture.replace('<script></script>', inlined())}
      <button type="submit">Continue</button></form>
      <script>
        var button = document.querySelector('button[type="submit"]');
        var line = document.querySelector('[role="status"]');
        window.record = { parsed: button.disabled, line: line.textContent };
        document.addEventListener('DOMContentLoaded', function () {
          window.record.started = [button.disabled, line.textContent];
        });
      </script></body>`;
    const dom = new JSDOM(html, { runScripts: 'dangerously' });
    const record = (dom.window as unknown as { record: { parsed: boolean; line: string; started: [boolean, string] } }).record;

    await vi.waitFor(() => {
      expect(record.started).toEqual([true, '']);
    });
    // Until the end of parsing the driver had not started: the button
    // was on, and the server's text still showed.
    expect(record.parsed).toBe(false);
    expect(record.line).toContain('This check runs a script in your browser.');
    expect(['module', 'shieldonElement', 'shieldonLib', 'shieldonDriver', 'challengeForm'].filter((name) => name in dom.window)).toEqual([]);
    dom.window.close();
  });
});
