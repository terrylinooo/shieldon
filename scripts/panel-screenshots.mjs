#!/usr/bin/env node
/*
 * Screenshots of the Shieldon admin panel, for visual parity between the
 * PHP package and its ports (contracts/panel/README.md, "Screenshots").
 *
 *   node scripts/panel-screenshots.mjs                    # mock server -> temp dir, compared with the baselines
 *   node scripts/panel-screenshots.mjs --update           # mock server -> contracts/panel/screenshots (new baselines)
 *   node scripts/panel-screenshots.mjs --base-url http://127.0.0.1:8000 --out shots
 *                                                         # a running server (seeded, clock frozen) -> shots/, compared
 *   node scripts/panel-screenshots.mjs --compare shots    # compare shots/ with the baselines, nothing taken
 *   node scripts/panel-screenshots.mjs --out mock --no-compare
 *   node scripts/panel-screenshots.mjs --base-url http://127.0.0.1:8000 --out port --baseline mock
 *                                                         # a port: its server against the mock, one Chromium
 *
 * Options:
 *   --base-url <origin>   Screenshot a running server instead of the mock. The
 *                         browser still asks for http://localhost/shieldon/...:
 *                         Chromium resolves localhost to the server's address and
 *                         port, so the server sees "Host: localhost" as in the cases.
 *   --out <dir>           Where the new screenshots go (default: a temp dir, or the
 *                         baselines with --update).
 *   --update              Write the baselines (contracts/panel/screenshots): taken
 *                         in a temp dir, copied over only when every page rendered
 *                         cleanly.
 *   --compare <dir>       Only compare <dir> with the baselines.
 *   --baseline <dir>      Compare with the screenshots in <dir> instead of the
 *                         committed baselines (contracts/panel/screenshots).
 *   --no-compare          Take the screenshots, do not compare them.
 *   --pages <A,B>         Only these pages (names of pages.json).
 *   --assets <dir>        The built frontend the mock serves (default: public/ of
 *                         the PHP repository; a port passes its own build).
 *   --chromium <path>     The Chromium binary (default: $CHROMIUM, then chromium,
 *                         chromium-browser, google-chrome on the PATH).
 *   --threshold <ratio>   The share of differing pixels a page may have (default 0:
 *                         none; 0.002 with --fuzzy).
 *   --fuzzy               Forgive a pixel whose match is one pixel away: text
 *                         anti-aliased by another Chromium build. Coarser: it can
 *                         miss a one-letter change.
 *   --serve               Only run the mock server (on --port, default 8123) for a look.
 *
 * Node 22 or later, nothing to install: it drives Chromium through the
 * DevTools protocol (Node's own WebSocket) and reads and writes PNG with
 * node:zlib, so the folder a port copies needs no package.json.
 */

import { spawn } from 'node:child_process';
import { createHmac } from 'node:crypto';
import { copyFileSync, existsSync, mkdirSync, mkdtempSync, readdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { tmpdir } from 'node:os';
import { delimiter, dirname, extname, join, resolve, sep } from 'node:path';
import { fileURLToPath } from 'node:url';
import { deflateSync, inflateSync } from 'node:zlib';

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const CONTRACT = join(ROOT, 'contracts', 'panel');
const SCREENSHOTS = join(CONTRACT, 'screenshots');
const PANEL_PATH = '/shieldon';
const ORIGIN = 'http://localhost';

/* ------------------------------------------------------------------ */
/* Command line                                                         */
/* ------------------------------------------------------------------ */

function parseArgs(argv) {
  const options = {
    baseUrl: null,
    out: null,
    update: false,
    compare: null,
    noCompare: false,
    pages: null,
    assets: join(ROOT, 'public'),
    chromium: process.env.CHROMIUM ?? null,
    threshold: null,
    baseline: SCREENSHOTS,
    fuzzy: false,
    serve: false,
    port: 8123,
  };
  const value = (i) => {
    if (argv[i + 1] === undefined) {
      throw new Error(`${argv[i]} needs a value`);
    }
    return argv[i + 1];
  };

  for (let i = 0; i < argv.length; i++) {
    switch (argv[i]) {
      case '--base-url': options.baseUrl = value(i).replace(/\/+$/, ''); i++; break;
      case '--out': options.out = resolve(value(i)); i++; break;
      case '--update': options.update = true; break;
      case '--compare': options.compare = resolve(value(i)); i++; break;
      case '--no-compare': options.noCompare = true; break;
      case '--pages': options.pages = value(i).split(',').map((p) => p.trim()).filter(Boolean); i++; break;
      case '--assets': options.assets = resolve(value(i)); i++; break;
      case '--chromium': options.chromium = value(i); i++; break;
      case '--threshold': options.threshold = Number(value(i)); i++; break;
      case '--baseline': options.baseline = resolve(value(i)); i++; break;
      case '--fuzzy': options.fuzzy = true; break;
      case '--serve': options.serve = true; break;
      case '--port': options.port = Number(value(i)); i++; break;
      case '--help': case '-h':
        process.stdout.write(readFileSync(fileURLToPath(import.meta.url), 'utf8').split('*/')[0] + '*/\n');
        process.exit(0);
        break;
      default: throw new Error(`Unknown option ${argv[i]} (see --help)`);
    }
  }

  options.threshold ??= options.fuzzy ? 0.002 : 0;

  return options;
}

function readJson(file) {
  return JSON.parse(readFileSync(file, 'utf8'));
}

/** The pages to take, with their screenshot names: Login.png, Login--mobile.png. */
function shots(only) {
  const config = readJson(join(SCREENSHOTS, 'pages.json'));
  const pages = only === null ? config.pages : config.pages.filter((page) => only.includes(page.name));

  if (only !== null && pages.length !== only.length) {
    throw new Error(`Unknown page in --pages; pages.json has ${config.pages.map((p) => p.name).join(', ')}`);
  }

  const list = [];

  for (const page of pages) {
    for (const viewport of page.viewports) {
      list.push({ ...page, viewport, file: viewport === 'desktop' ? `${page.name}.png` : `${page.name}--${viewport}.png`, size: config.viewports[viewport] });
    }
  }

  return { config, list };
}

/* ------------------------------------------------------------------ */
/* The mock server: the shell and the API, from the cases and the seed  */
/* ------------------------------------------------------------------ */

const PLACEHOLDER = /^<(any(?::[a-z|]+)?|ecosystem)>$/;

function deref(document, node) {
  let current = node;
  while (current !== null && typeof current === 'object' && typeof current.$ref === 'string') {
    current = current.$ref.slice(2).split('/').reduce((value, key) => value[key.replaceAll('~1', '/').replaceAll('~0', '~')], document);
  }
  return current;
}

/** The example openapi.json gives for an operation's answer, if any. */
function exampleFor(document, operations, operationId, status) {
  const operation = operations.get(operationId);
  const response = operation === undefined ? null : deref(document, operation.responses?.[String(status)] ?? null);
  const content = response?.content?.['application/json'];

  if (content === undefined) {
    return undefined;
  }
  if ('example' in content) {
    return content.example;
  }
  const first = content.examples === undefined ? undefined : Object.values(content.examples)[0];
  return first === undefined ? undefined : deref(document, first).value;
}

function typeOf(value) {
  if (value === null) return 'null';
  if (Array.isArray(value)) return 'array';
  if (Number.isInteger(value)) return 'integer';
  return typeof value;
}

/**
 * A case's expected answer with its placeholders filled: from the
 * operation's example where it has a value of the right type there, or a
 * plain value of the type.
 */
function fill(value, example) {
  if (typeof value === 'string' && PLACEHOLDER.test(value)) {
    const types = value === '<any>' || value === '<ecosystem>' ? null : value.slice(5, -1).split('|');
    const type = example === undefined ? undefined : typeOf(example);

    if (example !== undefined && (types === null || types.includes(type) || (types.includes('number') && type === 'integer'))) {
      return structuredClone(example);
    }

    const defaults = { string: 'sample', integer: 0, number: 0, boolean: false, array: [], object: {}, null: null };
    return types === null ? null : defaults[types[0]];
  }
  if (Array.isArray(value)) {
    // Items with an id take the example's item of that id, if any; others the item at their index.
    const match = (item, i) => {
      if (!Array.isArray(example)) {
        return undefined;
      }
      if (item !== null && typeof item === 'object' && 'id' in item) {
        return example.find((candidate) => candidate !== null && typeof candidate === 'object' && candidate.id === item.id);
      }
      return example[i];
    };
    return value.map((item, i) => fill(item, match(item, i)));
  }
  if (value !== null && typeof value === 'object') {
    return Object.fromEntries(Object.entries(value).map(([key, item]) => [key, fill(item, example !== null && typeof example === 'object' ? example[key] : undefined)]));
  }
  return value;
}

function requestKey(method, path, query) {
  const params = new URLSearchParams(Object.entries(query ?? {}).sort(([a], [b]) => (a < b ? -1 : a > b ? 1 : 0)));
  const search = params.toString();
  return `${method} ${path}${search === '' ? '' : `?${search}`}`;
}

/**
 * The answers the mock gives, by session state ("guest" or "signed_in")
 * and request: every successful GET of a case that runs on the fresh
 * seed, as ada (signed in) or as a guest, before the case changes
 * anything.
 */
function loadAnswers() {
  const document = readJson(join(CONTRACT, 'openapi.json'));
  const operations = new Map();

  for (const item of Object.values(document.paths)) {
    for (const operation of Object.values(item)) {
      operations.set(operation.operationId, operation);
    }
  }

  const answers = { guest: new Map(), signed_in: new Map() };
  const conflicts = [];
  const files = readdirSync(join(CONTRACT, 'cases')).filter((file) => file.endsWith('.json')).sort();
  const cases = new Map(files.map((file) => [file.slice(0, -5), readJson(join(CONTRACT, 'cases', file))]));

  // The page cases first: they hold what the pages ask for.
  const names = [...cases.keys()].sort((a, b) => Number(!a.includes('--screen-')) - Number(!b.includes('--screen-')) || (a < b ? -1 : 1));

  for (const name of names) {
    const item = cases.get(name);
    const state = item.actor.user === null ? 'guest' : item.actor.user === 'ada' && item.actor.sudo !== false ? 'signed_in' : null;

    if (state === null) {
      continue;
    }

    for (const step of item.steps) {
      const { request, expected } = step;

      if (request.method !== 'GET' || request.headers !== undefined) {
        break;
      }
      if (expected.status < 200 || expected.status > 299 || step.repeat !== undefined || step.advance !== undefined) {
        continue;
      }

      const key = requestKey('GET', request.path, request.query);
      const answer = {
        source: name,
        status: expected.status,
        headers: expected.headers,
        body: 'body' in expected ? fill(expected.body, exampleFor(document, operations, step.operationId, expected.status)) : undefined,
        bootstrap: expected.html === undefined ? undefined : fill(expected.html.bootstrap, { csrfToken: 'mock-csrf-token', appName: 'Shieldon' }),
        bytes: expected.bytes,
      };
      const known = answers[state].get(key);

      if (known === undefined) {
        answers[state].set(key, answer);
      } else if (JSON.stringify(known.body ?? known.bootstrap ?? null) !== JSON.stringify(answer.body ?? answer.bootstrap ?? null)) {
        conflicts.push(`${key}: ${known.source} and ${name} answer differently`);
      }
    }
  }

  const signIn = cases.get('verifyTwoFactor');
  const [password, code] = signIn.steps;

  return {
    answers,
    conflicts,
    client: readJson(join(CONTRACT, 'seed.json')).client,
    login: fill(password.expected.body, {}),
    twoFactor: fill(code.expected.body, {}),
    credentials: password.request.body,
    code: code.request.body.code,
  };
}

function escapeHtml(text) {
  return text.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);
}

/** The shell, as resources/views/panel.blade.php writes it. */
function shellHtml(assets, bootstrap) {
  const manifest = readJson(join(assets, 'manifest.json'));
  const entry = manifest['src/main.tsx'];
  const asset = (file) => `/vendor/shieldon/${file}`;
  const json = JSON.stringify(bootstrap).replace(/</g, '\\u003c').replace(/>/g, '\\u003e').replace(/&/g, '\\u0026');

  return `<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="color-scheme" content="light">
    <link rel="icon" type="image/png" sizes="32x32" href="${asset('favicon-32.png')}">
    <link rel="icon" type="image/svg+xml" sizes="any" href="${asset('favicon.svg')}">
    <link rel="apple-touch-icon" href="${asset('apple-touch-icon.png')}">
    <title>Shieldon</title>
    <style>
        :root { color-scheme: light; }
        .shieldon-shell-note { margin: 1rem; font-family: system-ui, sans-serif; }
    </style>
${(entry.css ?? []).map((css) => `    <link rel="stylesheet" href="${escapeHtml(asset(css))}">`).join('\n')}
</head>
<body>
    <div id="shieldon-panel">
        <p class="shieldon-shell-note">Loading the Shieldon panel…</p>
    </div>
    <noscript><p class="shieldon-shell-note">The Shieldon panel needs JavaScript. Turn it on and reload the page.</p></noscript>
    <script type="application/json" id="shieldon-panel-config">${json}</script>
    <script type="module" src="${escapeHtml(asset(entry.file))}"></script>
</body>
</html>
`;
}

const MIME = { '.js': 'text/javascript', '.css': 'text/css', '.svg': 'image/svg+xml', '.png': 'image/png', '.json': 'application/json', '.woff2': 'font/woff2' };

/**
 * A server that answers what the PHP panel answers on the fresh seed:
 * the shell, the assets, signing in as the cases do (password, then the
 * TOTP code), and every GET a case records. Anything else is a miss:
 * 404, and listed, so a page asking for something no case records fails.
 * So is a request without the seed's User-Agent: a real server records
 * it at the sign-in, and the audit log and the account page show it.
 */
export function startMock(assets, port = 0) {
  const data = loadAnswers();
  const misses = [];
  const security = { 'x-frame-options': 'DENY', 'content-security-policy': "frame-ancestors 'none'" };

  const server = createServer(async (req, res) => {
    const url = new URL(req.url, ORIGIN);
    const cookie = /(?:^|;\s*)mock_session=([a-z_]+)/.exec(req.headers.cookie ?? '')?.[1] ?? 'guest';
    const state = cookie === 'signed_in' ? 'signed_in' : 'guest';
    if (req.headers['user-agent'] !== data.client.user_agent) {
      misses.push(`${req.method} ${url.pathname} came with User-Agent "${req.headers['user-agent']}", not seed.json's client.user_agent "${data.client.user_agent}"`);
    }
    const send = (status, headers, body) => {
      res.writeHead(status, { ...security, ...headers });
      res.end(body);
    };
    const json = (status, body, extra = {}) => send(status, { 'content-type': 'application/json', ...extra }, JSON.stringify(body));

    if (url.pathname.startsWith('/vendor/shieldon/')) {
      const file = resolve(assets, `.${decodeURIComponent(url.pathname.slice('/vendor/shieldon'.length))}`);

      if (file.startsWith(assets + sep) && existsSync(file)) {
        return send(200, { 'content-type': MIME[extname(file)] ?? 'application/octet-stream', 'cache-control': 'no-store' }, readFileSync(file));
      }
      return send(404, { 'content-type': 'text/plain' }, 'Not found');
    }

    const path = url.pathname.startsWith(PANEL_PATH) ? url.pathname.slice(PANEL_PATH.length) || '/' : null;

    if (path === null) {
      return send(404, { 'content-type': 'text/plain' }, 'Not found');
    }

    // Signing in as verifyTwoFactor.json does: ada's password, then the code at the seed's "now".
    if (req.method === 'POST' && (path === '/api/auth/login' || path === '/api/auth/two-factor')) {
      const chunks = [];
      for await (const chunk of req) {
        chunks.push(chunk);
      }
      const body = JSON.stringify(JSON.parse(Buffer.concat(chunks).toString('utf8') || 'null'));

      if (path === '/api/auth/login' && body === JSON.stringify(data.credentials)) {
        return json(200, data.login, { 'set-cookie': 'mock_session=two_factor; Path=/; HttpOnly' });
      }
      if (path === '/api/auth/two-factor' && cookie === 'two_factor' && body === JSON.stringify({ code: data.code })) {
        return json(200, data.twoFactor, { 'set-cookie': 'mock_session=signed_in; Path=/; HttpOnly' });
      }
      misses.push(`no case for ${state} POST ${path} ${body}`);
      return json(422, { message: 'The mock signs in only as verifyTwoFactor.json does.', errors: {} });
    }

    const query = Object.fromEntries(url.searchParams);
    const key = requestKey(req.method === 'HEAD' ? 'GET' : req.method, path, query);
    const answer = data.answers[state].get(key);

    if (answer === undefined) {
      misses.push(`no case for ${state} ${key}`);
      if (!path.startsWith('/api/') && state === 'guest' && req.method === 'GET') {
        return send(302, { location: `${PANEL_PATH}/login` }, '');
      }
      return json(404, { message: `The mock has no case for ${key}.` });
    }

    if (answer.bootstrap !== undefined) {
      return send(answer.status, { 'content-type': 'text/html; charset=utf-8', 'cache-control': 'no-store, private' }, shellHtml(assets, answer.bootstrap));
    }
    if (answer.body === undefined) {
      return send(answer.status, {}, '');
    }
    return json(answer.status, answer.body);
  });

  return new Promise((done) => {
    server.listen(port, '127.0.0.1', () => done({ server, port: server.address().port, misses, conflicts: data.conflicts, code: data.code }));
  });
}

/* ------------------------------------------------------------------ */
/* Chromium, through the DevTools protocol                              */
/* ------------------------------------------------------------------ */

export function findChromium(preferred) {
  if (preferred !== null) {
    return preferred;
  }
  for (const name of ['chromium', 'chromium-browser', 'google-chrome', 'google-chrome-stable']) {
    for (const dir of (process.env.PATH ?? '').split(delimiter)) {
      if (dir !== '' && existsSync(join(dir, name))) {
        return join(dir, name);
      }
    }
  }
  throw new Error('No Chromium found: pass --chromium <path> or set CHROMIUM.');
}

export async function launchChromium(binary, target) {
  const profile = mkdtempSync(join(tmpdir(), 'panel-screenshots-profile-'));
  const args = [
    '--headless=new',
    '--remote-debugging-port=0',
    `--user-data-dir=${profile}`,
    '--no-first-run',
    '--no-default-browser-check',
    '--disable-extensions',
    '--disable-background-networking',
    '--disable-component-update',
    '--disable-sync',
    '--disable-gpu',
    '--hide-scrollbars',
    '--mute-audio',
    '--lang=en-US',
    '--force-color-profile=srgb',
    '--font-render-hinting=none',
    '--disable-lcd-text',
    '--disable-font-subpixel-positioning',
    '--force-device-scale-factor=1',
    `--host-resolver-rules=MAP localhost ${target}`,
    'about:blank',
  ];
  const child = spawn(binary, args, { stdio: ['ignore', 'ignore', 'pipe'] });
  const endpoint = await new Promise((done, fail) => {
    let text = '';
    const timer = setTimeout(() => fail(new Error(`Chromium did not start: ${text}`)), 30000);
    child.stderr.on('data', (chunk) => {
      text += chunk;
      const match = /DevTools listening on (ws:\/\/\S+)/.exec(text);
      if (match !== null) {
        clearTimeout(timer);
        done(match[1]);
      }
    });
    child.on('exit', (code) => fail(new Error(`Chromium exited (${code}): ${text}`)));
  });

  const socket = new WebSocket(endpoint);
  await new Promise((done, fail) => {
    socket.addEventListener('open', done, { once: true });
    socket.addEventListener('error', fail, { once: true });
  });

  let id = 0;
  const pending = new Map();
  const listeners = new Set();

  socket.addEventListener('message', (event) => {
    const message = JSON.parse(event.data);
    if (message.id !== undefined && pending.has(message.id)) {
      const { done, fail } = pending.get(message.id);
      pending.delete(message.id);
      if (message.error !== undefined) {
        fail(new Error(`${message.error.message} (${message.error.code})`));
      } else {
        done(message.result);
      }
    } else if (message.method !== undefined) {
      for (const listener of listeners) {
        listener(message);
      }
    }
  });

  const send = (method, params = {}, sessionId = undefined) => new Promise((done, fail) => {
    id += 1;
    pending.set(id, { done, fail });
    socket.send(JSON.stringify({ id, method, params, ...(sessionId === undefined ? {} : { sessionId }) }));
  });

  return {
    send,
    on: (listener) => {
      listeners.add(listener);
      return () => listeners.delete(listener);
    },
    close: async () => {
      // Browser.close lets Chromium's helper processes finish writing to the profile before it goes.
      const exited = new Promise((done) => (child.exitCode !== null ? done() : child.once('exit', done)));
      await Promise.race([send('Browser.close').catch(() => null), new Promise((done) => setTimeout(done, 5000))]);
      socket.close();
      await Promise.race([exited, new Promise((done) => setTimeout(done, 5000))]);
      child.kill();
      await exited;
      await new Promise((done) => setTimeout(done, 200));
      rmSync(profile, { recursive: true, force: true, maxRetries: 5, retryDelay: 100 });
    },
  };
}

/**
 * The fonts every page is pinned to: faces every machine can have
 * (Liberation Sans and Mono, DejaVu otherwise), so the text is laid out
 * alike on each.
 */
const FONT_FACES = [
  { family: 'Inter', weight: '100 549', name: 'Liberation Sans (or DejaVu Sans)', src: 'local("Liberation Sans"), local("LiberationSans"), local("DejaVu Sans")' },
  { family: 'Inter', weight: '550 900', name: 'Liberation Sans Bold (or DejaVu Sans Bold)', src: 'local("Liberation Sans Bold"), local("LiberationSans-Bold"), local("DejaVu Sans Bold")' },
  { family: 'SFMono-Regular', weight: '100 549', name: 'Liberation Mono (or DejaVu Sans Mono)', src: 'local("Liberation Mono"), local("LiberationMono"), local("DejaVu Sans Mono")' },
  { family: 'SFMono-Regular', weight: '550 900', name: 'Liberation Mono Bold (or DejaVu Sans Mono Bold)', src: 'local("Liberation Mono Bold"), local("LiberationMono-Bold"), local("DejaVu Sans Mono Bold")' },
];

/**
 * The pinned faces the browser does not have. Chromium would quietly draw
 * a missing one in another font, and every page would differ.
 */
const MISSING_FONTS = `(async () => {
  const missing = [];
  for (const face of ${JSON.stringify(FONT_FACES)}) {
    try { await new FontFace('panel-screenshots-probe', face.src).load(); } catch { missing.push(face.name); }
  }
  return missing;
})()`;

/**
 * Run in every document before its own scripts: the clock frozen at the
 * seed's "now" (it does not move), no animations or transitions, no
 * caret, and the fonts pinned (FONT_FACES).
 */
function pageSetup(now) {
  const fonts = FONT_FACES.map((face) => `@font-face { font-family: ${face.family}; font-weight: ${face.weight}; src: ${face.src}; }`).join('\n    ');

  return `(() => {
  const NOW = ${JSON.stringify(Date.parse(now))};
  const RealDate = Date;
  class FrozenDate extends RealDate {
    constructor(...args) { if (args.length === 0) { super(NOW); } else { super(...args); } }
    static now() { return NOW; }
  }
  FrozenDate.parse = RealDate.parse;
  FrozenDate.UTC = RealDate.UTC;
  globalThis.Date = FrozenDate;
  const css = ${JSON.stringify(`\n    ${fonts}\n    *, *::before, *::after { animation: none !important; transition: none !important; caret-color: transparent !important; scroll-behavior: auto !important; }\n  `)};
  const add = () => {
    const style = document.createElement('style');
    style.setAttribute('data-panel-screenshots', '');
    style.textContent = css;
    (document.head ?? document.documentElement).appendChild(style);
  };
  if (document.documentElement !== null) { add(); } else { document.addEventListener('DOMContentLoaded', add, { once: true }); }
})();`;
}

/** The state of the page the screenshot waits for, and what is wrong with it. */
const READY = `(() => {
  const root = document.getElementById('shieldon-panel');
  const busy = document.querySelectorAll('.animate-spin, [aria-busy="true"]').length;
  const loading = root === null || root.querySelector('.shieldon-shell-note') !== null || root.children.length === 0;
  const alerts = [...document.querySelectorAll('[role="alert"]')].map((node) => node.textContent.trim().replace(/\\s+/g, ' ').slice(0, 160));
  return { busy, loading, alerts, fonts: document.fonts.status, path: location.pathname, height: Math.ceil(document.documentElement.scrollHeight) };
})()`;

/**
 * A tab set up as every screenshot is taken: the seed's client (its
 * User-Agent on every request, as the cases send it), English, UTC, the
 * light scheme, reduced motion, and the page script of pageSetup().
 */
export async function openTab(browser, now, client) {
  const { targetId } = await browser.send('Target.createTarget', { url: 'about:blank' });
  const { sessionId } = await browser.send('Target.attachToTarget', { targetId, flatten: true });
  const send = (method, params) => browser.send(method, params, sessionId);
  const inflight = new Set();
  const failures = [];
  let lastActivity = Date.now();

  browser.on((message) => {
    if (message.sessionId !== sessionId) {
      return;
    }
    const { method, params } = message;
    if (method === 'Network.requestWillBeSent') {
      inflight.add(params.requestId);
      lastActivity = Date.now();
    } else if (method === 'Network.loadingFinished' || method === 'Network.loadingFailed') {
      inflight.delete(params.requestId);
      lastActivity = Date.now();
      if (method === 'Network.loadingFailed' && params.canceled !== true) {
        failures.push(params.errorText);
      }
    } else if (method === 'Network.responseReceived' && params.response.status >= 400) {
      failures.push(`${params.response.status} ${params.response.url}`);
    } else if (method === 'Runtime.exceptionThrown') {
      failures.push(`exception: ${params.exceptionDetails.exception?.description ?? params.exceptionDetails.text}`);
    }
  });

  await send('Page.enable');
  await send('Network.enable');
  await send('Runtime.enable');
  await send('Network.setCacheDisabled', { cacheDisabled: true });
  // The seed's client, as the cases send it: the server records it at the sign-in (audit log, last login).
  await send('Network.setUserAgentOverride', { userAgent: client.user_agent, acceptLanguage: 'en-US' });
  await send('Emulation.setTimezoneOverride', { timezoneId: 'UTC' });
  await send('Emulation.setLocaleOverride', { locale: 'en-US' });
  await send('Emulation.setEmulatedMedia', { media: 'screen', features: [{ name: 'prefers-color-scheme', value: 'light' }, { name: 'prefers-reduced-motion', value: 'reduce' }] });
  await send('Page.addScriptToEvaluateOnNewDocument', { source: pageSetup(now) });

  const evaluate = async (expression) => {
    const result = await send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
    if (result.exceptionDetails !== undefined) {
      throw new Error(result.exceptionDetails.exception?.description ?? result.exceptionDetails.text);
    }
    return result.result.value;
  };

  const missing = await evaluate(MISSING_FONTS);

  if (missing.length > 0) {
    throw new Error(`Chromium has no ${missing.join(', ')}: the pages would be drawn in another font. Install them (fonts-liberation on Debian and Ubuntu, ttf-liberation on Arch, liberation-fonts on Fedora and Alpine).`);
  }

  return {
    send,
    evaluate,
    failures,
    async viewport(size) {
      await send('Emulation.setDeviceMetricsOverride', { width: size.width, height: size.height, deviceScaleFactor: 1, mobile: size.mobile === true });
      await send('Emulation.setTouchEmulationEnabled', { enabled: size.mobile === true });
    },
    async goto(url) {
      failures.length = 0;
      await send('Page.navigate', { url });
      const deadline = Date.now() + 30000;
      let state;
      let quiet = 0;

      while (Date.now() < deadline) {
        await new Promise((done) => setTimeout(done, 100));
        state = await evaluate(READY).catch(() => null);
        const idle = inflight.size === 0 && Date.now() - lastActivity > 500;
        quiet = state !== null && idle && state.busy === 0 && !state.loading && state.fonts === 'loaded' ? quiet + 1 : 0;
        if (quiet >= 3) {
          await evaluate('new Promise((done) => requestAnimationFrame(() => requestAnimationFrame(() => done(true))))');
          return evaluate(READY);
        }
      }
      throw new Error(`${url} did not settle in 30 s: ${JSON.stringify(state)}, ${inflight.size} requests open`);
    },
    /**
     * The whole page: the viewport made as tall as the page (so what is
     * as tall as the screen, the sidebar, runs to the bottom), until the
     * height holds, then back to the screen's size.
     */
    async screenshot(size) {
      let height = size.height;
      for (let tries = 0; tries < 5; tries++) {
        const measured = Math.max((await evaluate(READY)).height, size.height);
        if (measured === height && tries > 0) {
          break;
        }
        height = measured;
        await send('Emulation.setDeviceMetricsOverride', { width: size.width, height, deviceScaleFactor: 1, mobile: size.mobile === true });
        await evaluate('new Promise((done) => requestAnimationFrame(() => requestAnimationFrame(() => done(true))))');
      }
      const { data } = await send('Page.captureScreenshot', { format: 'png', clip: { x: 0, y: 0, width: size.width, height, scale: 1 } });
      await this.viewport(size);
      return Buffer.from(data, 'base64');
    },
  };
}

/* ------------------------------------------------------------------ */
/* Signing in, as the cases do: the password, then the TOTP code        */
/* ------------------------------------------------------------------ */

function base32(text) {
  const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  let bits = '';
  for (const char of text.replace(/=+$/, '').toUpperCase()) {
    const index = alphabet.indexOf(char);
    if (index < 0) {
      throw new Error(`Not base32: ${text}`);
    }
    bits += index.toString(2).padStart(5, '0');
  }
  const bytes = [];
  for (let i = 0; i + 8 <= bits.length; i += 8) {
    bytes.push(parseInt(bits.slice(i, i + 8), 2));
  }
  return Buffer.from(bytes);
}

/** RFC 6238: six digits, 30-second steps, HMAC-SHA1. */
export function totp(secret, unixSeconds) {
  const counter = Buffer.alloc(8);
  counter.writeBigUInt64BE(BigInt(Math.floor(unixSeconds / 30)));
  const hmac = createHmac('sha1', base32(secret)).update(counter).digest();
  const offset = hmac[hmac.length - 1] & 0x0f;
  const number = (hmac.readUInt32BE(offset) & 0x7fffffff) % 1000000;
  return String(number).padStart(6, '0');
}

export async function signIn(tab, user, now) {
  const code = user.two_factor === null ? null : totp(user.two_factor.secret, Date.parse(now) / 1000);
  const script = `(async () => {
    const api = ${JSON.stringify(`${PANEL_PATH}/api`)};
    const headers = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/json' };
    const call = async (method, path, token, body) => {
      const response = await fetch(api + path, { method, credentials: 'same-origin', headers: token === null ? headers : { ...headers, 'X-CSRF-TOKEN': token }, body: body === undefined ? undefined : JSON.stringify(body) });
      const json = await response.json().catch(() => null);
      if (!response.ok) { throw new Error(method + ' ' + path + ': ' + response.status + ' ' + JSON.stringify(json)); }
      return json;
    };
    const guest = await call('GET', '/auth/session', null);
    let session = await call('POST', '/auth/login', guest.csrf_token, ${JSON.stringify({ username: user.username, password: user.password })});
    if (session.state === 'two_factor') {
      session = await call('POST', '/auth/two-factor', session.csrf_token, { code: ${JSON.stringify(code)} });
    }
    return session.state;
  })()`;
  const state = await tab.evaluate(script);

  if (state !== 'signed_in') {
    throw new Error(`Signing in as ${user.username} ended in state "${state}".`);
  }
}

/**
 * Whether the server saw the sign-in as the seed's client: the newest
 * audit entry (the sign-in, 28 on the seed) holds the address and the
 * User-Agent it recorded, and Audit.png and Account.png show them. Null
 * when it did, otherwise what is wrong.
 */
export async function checkClient(tab, client) {
  const entry = await tab.evaluate(`(async () => {
    const response = await fetch(${JSON.stringify(`${PANEL_PATH}/api/audit?page=1&per_page=25`)}, { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
    const json = await response.json().catch(() => null);
    return response.ok ? json?.data?.[0] ?? null : { status: response.status };
  })()`);

  if (entry === null || entry.event !== 'session.login') {
    return `the newest audit entry is not the sign-in: ${JSON.stringify(entry)}`;
  }
  if (entry.ip !== client.ip || entry.user_agent !== client.user_agent) {
    return `the server recorded the sign-in from ${entry.ip} with User-Agent "${entry.user_agent}", not seed.json's client (${client.ip}, "${client.user_agent}"): reach it at ${client.ip} (run it on the loopback address, or have it trust the proxy in between) and keep the User-Agent the harness sends`;
  }
  return null;
}

/* ------------------------------------------------------------------ */
/* PNG                                                                  */
/* ------------------------------------------------------------------ */

const CRC_TABLE = Array.from({ length: 256 }, (_, n) => {
  let c = n;
  for (let k = 0; k < 8; k++) {
    c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
  }
  return c >>> 0;
});

function crc32(buffer) {
  let c = 0xffffffff;
  for (const byte of buffer) {
    c = CRC_TABLE[(c ^ byte) & 0xff] ^ (c >>> 8);
  }
  return (c ^ 0xffffffff) >>> 0;
}

/** An 8-bit, non-interlaced PNG (grey, RGB, grey+alpha, RGBA or palette) as RGBA pixels. */
export function decodePng(buffer) {
  if (buffer.readUInt32BE(0) !== 0x89504e47 || buffer.readUInt32BE(4) !== 0x0d0a1a0a) {
    throw new Error('Not a PNG');
  }
  let offset = 8;
  let header = null;
  let palette = null;
  let transparency = null;
  const idat = [];

  while (offset < buffer.length) {
    const length = buffer.readUInt32BE(offset);
    const type = buffer.toString('latin1', offset + 4, offset + 8);
    const data = buffer.subarray(offset + 8, offset + 8 + length);
    if (type === 'IHDR') {
      header = { width: data.readUInt32BE(0), height: data.readUInt32BE(4), depth: data[8], color: data[9], interlace: data[12] };
    } else if (type === 'PLTE') {
      palette = data;
    } else if (type === 'tRNS') {
      transparency = data;
    } else if (type === 'IDAT') {
      idat.push(data);
    } else if (type === 'IEND') {
      break;
    }
    offset += 12 + length;
  }

  const channels = { 0: 1, 2: 3, 3: 1, 4: 2, 6: 4 }[header.color];
  if (header.depth !== 8 || header.interlace !== 0 || channels === undefined) {
    throw new Error(`Unsupported PNG: depth ${header.depth}, color type ${header.color}, interlace ${header.interlace}`);
  }

  const { width, height } = header;
  const raw = inflateSync(Buffer.concat(idat));
  const stride = width * channels;
  const lines = Buffer.alloc(stride * height);

  for (let y = 0; y < height; y++) {
    const filter = raw[y * (stride + 1)];
    const line = raw.subarray(y * (stride + 1) + 1, (y + 1) * (stride + 1));
    const out = lines.subarray(y * stride, (y + 1) * stride);
    const up = y === 0 ? null : lines.subarray((y - 1) * stride, y * stride);
    for (let x = 0; x < stride; x++) {
      const a = x >= channels ? out[x - channels] : 0;
      const b = up === null ? 0 : up[x];
      const c = up !== null && x >= channels ? up[x - channels] : 0;
      let value = line[x];
      if (filter === 1) value += a;
      else if (filter === 2) value += b;
      else if (filter === 3) value += (a + b) >> 1;
      else if (filter === 4) {
        const p = a + b - c;
        const pa = Math.abs(p - a);
        const pb = Math.abs(p - b);
        const pc = Math.abs(p - c);
        value += pa <= pb && pa <= pc ? a : pb <= pc ? b : c;
      }
      out[x] = value & 0xff;
    }
  }

  const pixels = Buffer.alloc(width * height * 4);
  for (let i = 0; i < width * height; i++) {
    const s = i * channels;
    let rgba;
    if (header.color === 6) rgba = [lines[s], lines[s + 1], lines[s + 2], lines[s + 3]];
    else if (header.color === 2) rgba = [lines[s], lines[s + 1], lines[s + 2], 255];
    else if (header.color === 0) rgba = [lines[s], lines[s], lines[s], 255];
    else if (header.color === 4) rgba = [lines[s], lines[s], lines[s], lines[s + 1]];
    else {
      const index = lines[s];
      rgba = [palette[index * 3], palette[index * 3 + 1], palette[index * 3 + 2], transparency !== null && index < transparency.length ? transparency[index] : 255];
    }
    pixels.set(rgba, i * 4);
  }

  return { width, height, pixels };
}

/** RGBA pixels as a PNG. */
export function encodePng({ width, height, pixels }) {
  const stride = width * 4;
  const raw = Buffer.alloc((stride + 1) * height);
  for (let y = 0; y < height; y++) {
    raw[y * (stride + 1)] = 0;
    pixels.copy(raw, y * (stride + 1) + 1, y * stride, (y + 1) * stride);
  }
  const chunk = (type, data) => {
    const head = Buffer.alloc(8);
    head.writeUInt32BE(data.length, 0);
    head.write(type, 4, 'latin1');
    const crc = Buffer.alloc(4);
    crc.writeUInt32BE(crc32(Buffer.concat([head.subarray(4), data])), 0);
    return Buffer.concat([head, data, crc]);
  };
  const header = Buffer.alloc(13);
  header.writeUInt32BE(width, 0);
  header.writeUInt32BE(height, 4);
  header.set([8, 6, 0, 0, 0], 8);
  return Buffer.concat([
    Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]),
    chunk('IHDR', header),
    chunk('IDAT', deflateSync(raw, { level: 9 })),
    chunk('IEND', Buffer.alloc(0)),
  ]);
}

/* ------------------------------------------------------------------ */
/* Comparing                                                            */
/* ------------------------------------------------------------------ */

/** A channel may differ by this much before the pixel counts as different. */
const TOLERANCE = 16;

function close(one, i, other, j) {
  for (let c = 0; c < 4; c++) {
    if (Math.abs(one.pixels[i + c] - other.pixels[j + c]) > TOLERANCE) {
      return false;
    }
  }
  return true;
}

/**
 * Whether a pixel of the baseline has its match one pixel away in the
 * other image, or the other's pixel one pixel away in the baseline: text
 * anti-aliased a little differently by another Chromium build, or a glyph
 * edge half a pixel over, is not a difference.
 */
function nearby(baseline, b, actual, x, y) {
  const a = (y * actual.width + x) * 4;
  for (let dy = -1; dy <= 1; dy++) {
    for (let dx = -1; dx <= 1; dx++) {
      const nx = x + dx;
      const ny = y + dy;
      if ((dx === 0 && dy === 0) || nx < 0 || ny < 0) {
        continue;
      }
      if (nx < actual.width && ny < actual.height && close(baseline, b, actual, (ny * actual.width + nx) * 4)) {
        return true;
      }
      if (nx < baseline.width && ny < baseline.height && close(actual, a, baseline, (ny * baseline.width + nx) * 4)) {
        return true;
      }
    }
  }
  return false;
}

/**
 * Two screenshots compared pixel by pixel, outside the allow-list's
 * regions. A pixel in one and not the other (a page longer than the
 * baseline) differs. The diff image is the baseline faded, the pixels
 * that differ in red, the regions allowed in blue.
 */
export function comparePng(baseline, actual, regions, fuzzy = false) {
  const width = Math.max(baseline.width, actual.width);
  const height = Math.max(baseline.height, actual.height);
  const pixels = Buffer.alloc(width * height * 4);
  const masked = (x, y) => regions.some((r) => x >= r.x && x < r.x + r.width && y >= r.y && y < r.y + (r.height ?? Infinity));
  let differing = 0;
  let compared = 0;

  for (let y = 0; y < height; y++) {
    for (let x = 0; x < width; x++) {
      const o = (y * width + x) * 4;
      const inBase = x < baseline.width && y < baseline.height;
      const inActual = x < actual.width && y < actual.height;
      const b = inBase ? (y * baseline.width + x) * 4 : -1;
      const a = inActual ? (y * actual.width + x) * 4 : -1;
      const grey = inBase ? Math.round((baseline.pixels[b] + baseline.pixels[b + 1] + baseline.pixels[b + 2]) / 3) : 255;
      const faded = 255 - Math.round((255 - grey) * 0.25);

      if (masked(x, y)) {
        pixels.set([faded * 0.7, faded * 0.8, 255, 255], o);
        continue;
      }
      compared += 1;
      const same = inBase && inActual && (close(baseline, b, actual, a) || (fuzzy && nearby(baseline, b, actual, x, y)));
      if (same) {
        pixels.set([faded, faded, faded, 255], o);
      } else {
        differing += 1;
        pixels.set([230, 30, 40, 255], o);
      }
    }
  }

  return { differing, compared, ratio: compared === 0 ? 0 : differing / compared, sizeMatches: baseline.width === actual.width && baseline.height === actual.height, diff: { width, height, pixels } };
}

/**
 * The screenshots of <dir> compared with the baselines, outside the
 * allow-list. A screenshot missing on either side fails, even one the
 * allow-list leaves out whole. Returns how many failed.
 */
export function compareDirectories(dir, names, { baseline: baselines, threshold, fuzzy }) {
  const allowlist = readJson(join(SCREENSHOTS, 'allowlist.json'));
  const diffDir = join(dir, 'diff');
  rmSync(diffDir, { recursive: true, force: true });
  mkdirSync(diffDir, { recursive: true });
  let failed = 0;

  for (const file of names) {
    const entries = allowlist.entries.filter((entry) => entry.screenshot === file);
    const baselineFile = join(baselines, file);
    const actualFile = join(dir, file);
    const missing = [[actualFile, dir], [baselineFile, `the baselines (${baselines})`]].find(([path]) => !existsSync(path));

    if (missing !== undefined) {
      console.log(`FAIL  ${file}  missing in ${missing[1]}`);
      failed += 1;
      continue;
    }
    if (entries.some((entry) => entry.regions === 'all')) {
      console.log(`skip  ${file}  (allow-listed: ${entries.find((entry) => entry.regions === 'all').reason})`);
      continue;
    }

    const result = comparePng(decodePng(readFileSync(baselineFile)), decodePng(readFileSync(actualFile)), entries.flatMap((entry) => entry.regions), fuzzy);
    const ok = result.ratio <= threshold;
    const percent = (result.ratio * 100).toFixed(3);

    if (result.differing > 0) {
      writeFileSync(join(diffDir, file), encodePng(result.diff));
    }
    console.log(`${ok ? 'ok  ' : 'FAIL'}  ${file}  ${result.differing} of ${result.compared} pixels differ (${percent}%)${result.sizeMatches ? '' : ', size differs'}${result.differing > 0 ? `  -> ${join(diffDir, file)}` : ''}`);
    failed += ok ? 0 : 1;
  }

  console.log(failed === 0 ? `Every screenshot matches ${baselines}.` : `${failed} screenshot(s) differ from ${baselines}; the diff images mark the pixels in red.`);

  return failed;
}

/* ------------------------------------------------------------------ */
/* Main                                                                 */
/* ------------------------------------------------------------------ */

/**
 * Every screenshot of the list, into <out>, and browser.json. Returns
 * what went wrong: a page that did not render cleanly, a sign-in the
 * server did not record as the seed's client, cases that disagree.
 */
async function take(options, list, seed, out) {
  const mock = options.baseUrl === null ? await startMock(options.assets) : null;
  const target = mock === null ? new URL(options.baseUrl).host : `127.0.0.1:${mock.port}`;
  const browser = await launchChromium(findChromium(options.chromium), target);
  const problems = [];

  if (mock !== null && mock.conflicts.length > 0) {
    // The first answer would win silently and a drifting case change a baseline.
    problems.push(`the cases disagree:\n      ${mock.conflicts.join('\n      ')}`);
  }

  try {
    mkdirSync(out, { recursive: true });

    // The baselines say which browser took them: another build anti-aliases text a little differently.
    const version = await browser.send('Browser.getVersion');
    writeFileSync(join(out, 'browser.json'), `${JSON.stringify({ product: version.product, platform: process.platform }, null, 4)}\n`);

    const tab = await openTab(browser, seed.now, seed.client);
    const user = seed.users.find((item) => item.username === 'ada');
    let signedIn = false;

    // The guest's pages first: signing in once serves every other page.
    for (const shot of [...list].sort((a, b) => Number(b.guest === true) - Number(a.guest === true))) {
      const misses = mock === null ? 0 : mock.misses.length;
      const issues = [];

      if (shot.guest !== true && !signedIn) {
        await tab.viewport(shot.size);
        await tab.goto(`${ORIGIN}${PANEL_PATH}/login`);
        await signIn(tab, user, seed.now);
        signedIn = true;

        const client = await checkClient(tab, seed.client);
        if (client !== null) {
          problems.push(`sign-in: ${client}`);
          console.log(`BAD   sign-in\n      ${client}`);
        }
      }

      await tab.viewport(shot.size);
      const state = await tab.goto(`${ORIGIN}${PANEL_PATH}${shot.path}`);
      const expectedPath = `${PANEL_PATH}${shot.path === '/' ? '' : shot.path}`;
      issues.push(...tab.failures);

      if (state.path.replace(/\/$/, '') !== expectedPath.replace(/\/$/, '')) {
        issues.push(`ended on ${state.path}`);
      }
      issues.push(...state.alerts.map((alert) => `alert: ${alert}`));
      if (mock !== null) {
        issues.push(...mock.misses.slice(misses).map((miss) => `mock: ${miss}`));
      }

      writeFileSync(join(out, shot.file), await tab.screenshot(shot.size));
      console.log(`${issues.length === 0 ? 'took' : 'BAD '}  ${shot.file}${issues.length === 0 ? '' : `\n      ${issues.join('\n      ')}`}`);
      if (issues.length > 0) {
        problems.push(shot.file);
      }
    }
  } finally {
    await browser.close();
    mock?.server.close();
  }

  return problems;
}

async function main() {
  const options = parseArgs(process.argv.slice(2));
  const { list } = shots(options.pages);
  const seed = readJson(join(CONTRACT, 'seed.json'));

  if (options.serve) {
    const mock = await startMock(options.assets, options.port);
    console.log(`The mock panel is at http://127.0.0.1:${mock.port}${PANEL_PATH}/login (sign in as ada, code ${mock.code}). Ctrl-C stops it.`);
    return;
  }

  if (options.compare !== null) {
    process.exitCode = compareDirectories(options.compare, list.map((shot) => shot.file), options) > 0 ? 1 : 0;
    return;
  }
  if (options.update && options.out !== null) {
    throw new Error('--update writes the baselines (contracts/panel/screenshots): leave --out out.');
  }

  // New baselines are taken aside first, and replace the committed ones only when every page rendered cleanly.
  const out = options.out ?? mkdtempSync(join(tmpdir(), 'panel-screenshots-'));
  const problems = await take(options, list, seed, out);

  if (problems.length > 0) {
    console.log(`Not clean: ${problems.join('; ')}${options.update ? `. The baselines are left as they were; the screenshots are in ${out}.` : ''}`);
    process.exitCode = 1;
    return;
  }

  if (options.update) {
    for (const file of [...list.map((shot) => shot.file), 'browser.json']) {
      copyFileSync(join(out, file), join(SCREENSHOTS, file));
    }
    rmSync(out, { recursive: true, force: true });
    console.log(`New baselines in ${SCREENSHOTS}`);
    return;
  }

  console.log(`Screenshots in ${out}`);

  if (!options.noCompare) {
    process.exitCode = compareDirectories(out, list.map((shot) => shot.file), options) > 0 ? 1 : 0;
  }
}

if (process.argv[1] !== undefined && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  main().catch((error) => {
    console.error(error instanceof Error ? error.message : error);
    process.exitCode = 1;
  });
}
