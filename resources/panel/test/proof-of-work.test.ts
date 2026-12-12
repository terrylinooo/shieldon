// The browser script of the proof-of-work CAPTCHA (src/Core/Captcha), which
// ProofOfWorkCaptcha inlines in the challenge page. It ships with the PHP
// package, not the panel; its tests run here for jsdom and coverage.
import { JSDOM } from 'jsdom';
import { createHash } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { challengeForm, navigate } from '../../../src/Core/Captcha/scripts/challenge-form.js';
import { find, fromHex, MAX_LIMIT, sha256, solve, start as startDriver, toHex } from '../../../src/Core/Captcha/scripts/proof-of-work.js';

const CAPTCHA = resolve(import.meta.dirname, '../../../src/Core/Captcha');
const read = (file: string): string => readFileSync(`${CAPTCHA}/scripts/${file}`, 'utf8');

// A form ProofOfWorkCaptcha rendered, its <script> left empty
// (tests/Core/Captcha/ProofOfWorkCaptchaTest.php keeps it in step with the
// PHP side, and checks that the driver accepts ANSWER for it).
const fixture = readFileSync(resolve(import.meta.dirname, 'fixtures/proof-of-work-form.html'), 'utf8').trim();
const ANSWER = 301;
const SALT = /data-salt="([a-f0-9]{32})"/.exec(fixture)?.[1] ?? '';
const CHALLENGE = /data-challenge="([a-f0-9]{64})"/.exec(fixture)?.[1] ?? '';

/** start() with the shared code, as inline.js calls it. */
function start(container: Element | null): Promise<number> {
  return startDriver(container, { challengeForm, navigate });
}

/** The <script> Html::script() renders: inline.js with its two markers replaced. */
function inlined(): string {
  const source = read('inline.js')
    .replace('/* shieldon:lib */', () => read('challenge-form.js'))
    .replace('/* shieldon:driver */', () => read('proof-of-work.js'));

  return `<script>${source}</script>`;
}

function nodeSha256(text: string): string {
  return createHash('sha256').update(text, 'latin1').digest('hex');
}

/** The challenge page's form around the driver's markup, attached to the document. */
function page(markup: string = fixture, buttons = '<button type="submit">Continue</button>'): HTMLFormElement {
  document.body.innerHTML = `<form method="post" action="/shieldon/challenge">${markup}${buttons}</form>`;

  return document.querySelector('form') as HTMLFormElement;
}

function container(): HTMLElement {
  return document.querySelector('.shieldon-pow-captcha') as HTMLElement;
}

function status(): string | null {
  return document.querySelector('[role="status"]')?.textContent ?? null;
}

function answer(form: HTMLFormElement): FormDataEntryValue | null {
  return new FormData(form).get('shieldon_pow');
}

function disabled(form: HTMLFormElement): boolean[] {
  return Array.from(form.querySelectorAll<HTMLButtonElement | HTMLInputElement>('button, input[type="submit"]'), (button) => button.disabled);
}

/**
 * Record each submission (whether the script had blocked it, and whether
 * the buttons were off) instead of navigating, which jsdom cannot do.
 * Listen after start(), so the script's own listener has run.
 */
function submissions(form: HTMLFormElement): { blocked: boolean; buttonsOff: boolean }[] {
  const sent: { blocked: boolean; buttonsOff: boolean }[] = [];
  form.addEventListener('submit', (event) => {
    sent.push({ blocked: event.defaultPrevented, buttonsOff: disabled(form).every(Boolean) });
    event.preventDefault();
  });

  return sent;
}

afterEach(() => {
  document.body.innerHTML = '';
  vi.unstubAllGlobals();
});

describe('sha256', () => {
  it('matches the FIPS 180-2 test vectors', () => {
    expect(toHex(sha256(''))).toBe('e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855');
    expect(toHex(sha256('abc'))).toBe('ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad');
    expect(toHex(sha256('abcdbcdecdefdefgefghfghighijhijkijkljklmklmnlmnomnopnopq')))
      .toBe('248d6a61d20638b8e5c026930c3e6039a33ce45964ff2167f6ecedd419db06c1');
    expect(toHex(sha256('abcdefghbcdefghicdefghijdefghijkefghijklfghijklmghijklmnhijklmnoijklmnopjklmnopqklmnopqrlmnopqrsmnopqrstnopqrstu')))
      .toBe('cf5b16a778af8380036ce59e7b0492370b249b11e8f07a51afac45037afee9d1');
    expect(toHex(sha256('a'.repeat(1_000_000)))).toBe('cdc76e5c9914fb9281a1c7e284d73e67f1809a48a497200e046d39ccc7112cd0');
  });

  it('agrees with Node on every length around the block and padding boundaries', () => {
    for (let length = 0; length <= 200; length++) {
      const text = Array.from({ length }, (_, i) => String.fromCharCode((i * 37 + length) % 256)).join('');
      expect(toHex(sha256(text)), `length ${length}`).toBe(nodeSha256(text));
    }
  });

  it('agrees with PHP on the challenge it published', () => {
    expect(toHex(sha256(`${SALT}${ANSWER}`))).toBe(CHALLENGE);
  });
});

describe('hex', () => {
  it('turns a digest into words and back', () => {
    const hex = nodeSha256('shieldon');

    expect(toHex(fromHex(hex) ?? [])).toBe(hex);
    expect(fromHex('0'.repeat(56) + 'ffffffff')?.[7]).toBe(-1);
  });

  it('refuses anything but 64 lower-case hexadecimal digits', () => {
    expect(fromHex('')).toBeNull();
    expect(fromHex('a'.repeat(63))).toBeNull();
    expect(fromHex('a'.repeat(65))).toBeNull();
    expect(fromHex('A'.repeat(64))).toBeNull();
    expect(fromHex('g'.repeat(64))).toBeNull();
  });
});

describe('solve', () => {
  it('finds the number of the challenge PHP published', async () => {
    await expect(solve(SALT, CHALLENGE, 1000)).resolves.toBe(ANSWER);
  });

  it('finds the numbers at both ends of the range', async () => {
    await expect(solve(SALT, nodeSha256(`${SALT}0`), 5000)).resolves.toBe(0);
    await expect(solve(SALT, nodeSha256(`${SALT}5000`), 5000)).resolves.toBe(5000);
  });

  /** Count the turns given to the browser through a MessageChannel. */
  function channels(): { made: number } {
    const count = { made: 0 };
    const Channel = globalThis.MessageChannel;
    vi.stubGlobal('MessageChannel', class extends Channel {
      constructor() {
        super();
        count.made++;
      }
    });

    return count;
  }

  it('gives the browser a turn between time slices, through a MessageChannel, and still finds the number', async () => {
    let now = 0;
    // Every look at the clock is 50 ms later: each batch ends a slice.
    vi.spyOn(Date, 'now').mockImplementation(() => (now += 50));
    const timeout = vi.spyOn(globalThis, 'setTimeout');
    const turns = channels();

    await expect(solve(SALT, nodeSha256(`${SALT}3456`), 5000)).resolves.toBe(3456);
    expect(turns.made).toBe(3);
    // Timers, which hidden tabs slow down, are not used.
    expect(timeout).not.toHaveBeenCalled();
  });

  it('gives fewer, longer slices in a hidden tab, but still yields', async () => {
    let now = 0;
    vi.spyOn(Date, 'now').mockImplementation(() => (now += 50));
    vi.spyOn(document, 'hidden', 'get').mockReturnValue(true);
    const turns = channels();

    await expect(solve(SALT, nodeSha256(`${SALT}45678`), 50_000)).resolves.toBe(45678);
    // 46 batches, 50 ms each: a turn about every second, not every batch.
    expect(turns.made).toBe(2);
  });

  it('falls back to a timer in browsers without MessageChannel', async () => {
    let now = 0;
    vi.spyOn(Date, 'now').mockImplementation(() => (now += 50));
    vi.stubGlobal('MessageChannel', undefined);
    const timeout = vi.spyOn(globalThis, 'setTimeout');

    await expect(solve(SALT, nodeSha256(`${SALT}3456`), 5000)).resolves.toBe(3456);
    expect(timeout).toHaveBeenCalledTimes(3);
  });

  it('gives up when no number up to the maximum fits', async () => {
    await expect(solve(SALT, nodeSha256(`${SALT}1001`), 1000)).resolves.toBe(-1);
    expect(find(SALT, 0, 10, fromHex(nodeSha256(`${SALT}11`)) ?? [])).toBe(-1);
  });

  it('refuses malformed values without searching', async () => {
    const challenge = nodeSha256(`${SALT}1`);

    for (const [salt, hex, max] of [
      [SALT, challenge.toUpperCase(), 1000],
      [SALT, 'not a digest', 1000],
      ['', challenge, 1000],
      ['<script>', challenge, 1000],
      [SALT, challenge, Number.NaN],
      [SALT, challenge, -1],
      [SALT, challenge, 1.5],
      [SALT, challenge, MAX_LIMIT + 1],
    ] as const) {
      await expect(solve(salt, hex, max), `${salt} ${hex} ${max}`).resolves.toBe(-1);
    }
  });

  it('allows the same highest maximum as the PHP driver', () => {
    const php = readFileSync(`${CAPTCHA}/ProofOfWorkCaptcha.php`, 'utf8');

    expect(Number(/MAX_MAX_NUMBER = ([\d_]+);/.exec(php)?.[1]?.replaceAll('_', ''))).toBe(MAX_LIMIT);
  });
});

describe('start', () => {
  it('keeps the form from being sent while it works, then fills in the number and submits it with the buttons off', async () => {
    const form = page();

    expect(status()).toMatch(/^This check runs a script in your browser\./);

    const solving = start(container());
    const sent = submissions(form);

    expect(disabled(form)).toEqual([true]);
    expect(status()).toBe('Checking your browser…');
    // Sent early (by another script, or Enter in a field): blocked.
    form.requestSubmit();
    expect(sent).toEqual([{ blocked: true, buttonsOff: true }]);

    await expect(solving).resolves.toBe(ANSWER);

    expect(answer(form)).toBe(String(ANSWER));
    expect(new FormData(form).get('shieldon_pow_token')).toMatch(new RegExp(`^${SALT}\\.1728000300\\.1000\\.${CHALLENGE}\\.`));
    expect(status()).toBe('Done. Continuing…');
    // Sent, and the buttons stay off: a second click cannot post the spent token.
    expect(sent).toEqual([{ blocked: true, buttonsOff: true }, { blocked: false, buttonsOff: true }]);
    expect(disabled(form)).toEqual([true]);
  });

  it('turns off every submit button of the form and leaves other buttons alone', async () => {
    const form = page(fixture.replace('data-submit="auto"', 'data-submit="manual"'), '<button>Send</button><input type="submit" value="Go"><button type="button">Help</button>');

    const solving = start(container());

    expect(disabled(form)).toEqual([true, true, false]);
    await solving;
    expect(disabled(form)).toEqual([false, false, false]);
  });

  it('waits for the visitor after a failed try instead of sending the form itself', async () => {
    const form = page(fixture.replace('data-submit="auto"', 'data-submit="manual"'));
    const solving = start(container());
    const sent = submissions(form);

    await expect(solving).resolves.toBe(ANSWER);

    expect(answer(form)).toBe(String(ANSWER));
    expect(status()).toBe('Done. Press the button to continue.');
    expect(disabled(form)).toEqual([false]);
    expect(sent).toEqual([]);
    form.requestSubmit();
    expect(sent).toEqual([{ blocked: false, buttonsOff: false }]);
  });

  it('falls back to submit() in browsers without requestSubmit()', async () => {
    const form = page();
    Object.defineProperty(form, 'requestSubmit', { value: undefined });
    const submit = vi.spyOn(form, 'submit').mockImplementation(() => undefined);

    await expect(start(container())).resolves.toBe(ANSWER);
    expect(submit).toHaveBeenCalledOnce();
  });

  it('says so and gives the buttons back when no number fits', async () => {
    // A challenge altered on the way: its number is above the maximum.
    const form = page(fixture.replace(CHALLENGE, nodeSha256(`${SALT}1001`)));
    const solving = start(container());
    const sent = submissions(form);

    await expect(solving).resolves.toBe(-1);

    expect(status()).toBe('Your browser could not finish the check. Send the form to try a new one.');
    expect(answer(form)).toBe('');
    expect(disabled(form)).toEqual([false]);
    expect(sent).toEqual([]);
    // The visitor may send it now, to get a new challenge.
    form.requestSubmit();
    expect(sent).toEqual([{ blocked: false, buttonsOff: false }]);
  });

  it('fails without an answer field or without the challenge values', async () => {
    page(fixture.replace('<input type="hidden" name="shieldon_pow" value="">', ''));
    await expect(start(container())).resolves.toBe(-1);
    expect(status()).toBe('Your browser could not finish the check. Send the form to try a new one.');

    // No values and no texts: the status ends up empty.
    page('<div class="shieldon-pow-captcha"><p class="shieldon-pow-status" role="status">Static</p><input type="hidden" name="shieldon_pow"></div>');
    await expect(start(container())).resolves.toBe(-1);
    expect(status()).toBe('');
  });

  it('works outside a form and without a status line', async () => {
    document.body.innerHTML = fixture.replace(/<p class="shieldon-pow-status"[^>]*>.*?<\/p>/, '');

    await expect(start(container())).resolves.toBe(ANSWER);
    expect((document.querySelector('input[name="shieldon_pow"]') as HTMLInputElement).value).toBe(String(ANSWER));
  });

  it('ignores an element that is not the driver\'s', async () => {
    document.body.innerHTML = '<div class="other"></div>';

    await expect(start(null)).resolves.toBe(-1);
    await expect(start(document.querySelector('.other'))).resolves.toBe(-1);
  });
});

describe('inlined by Html::script()', () => {
  it('waits for the page to be parsed, so the button after it is turned off too, and keeps it off when submitting', async () => {
    // The challenge page in parse order: the form, the CAPTCHA and its
    // script, then the button. A script after it records what happens.
    const html = `<!DOCTYPE html><body><form method="post" action="/shieldon/challenge">
      ${fixture.replace('<script></script>', inlined())}
      <button type="submit">Continue</button></form>
      <script>
        var form = document.querySelector('form');
        var button = document.querySelector('button');
        var line = document.querySelector('[role="status"]');
        window.record = { parsed: button.disabled };
        document.addEventListener('DOMContentLoaded', function () {
          window.record.working = [button.disabled, line.textContent];
        });
        form.addEventListener('submit', function (event) {
          window.record.submitted = [button.disabled, form.elements.shieldon_pow.value];
          event.preventDefault();
        });
      </script></body>`;
    const dom = new JSDOM(html, { runScripts: 'dangerously' });
    const record = (): Record<string, unknown> => (dom.window as unknown as { record: Record<string, unknown> }).record;

    await vi.waitFor(() => {
      expect(record().submitted).toEqual([true, String(ANSWER)]);
    });
    expect(record().working).toEqual([true, 'Checking your browser…']);
    // The global scope is left alone.
    expect(['module', 'shieldonElement', 'shieldonLib', 'shieldonDriver', 'challengeForm'].filter((name) => name in dom.window)).toEqual([]);
    dom.window.close();
  });

  it('starts at once when the page is already parsed', async () => {
    const form = page(fixture.replace('<script></script>', ''));
    const sent = submissions(form);
    const element = document.createElement('script');
    element.textContent = /<script>([\s\S]*)<\/script>/.exec(inlined())?.[1] ?? '';

    container().after(element);

    expect(disabled(form)).toEqual([true]);
    await vi.waitFor(() => {
      expect(sent).toEqual([{ blocked: false, buttonsOff: true }]);
    });
    expect(answer(form)).toBe(String(ANSWER));
  });
});
