/*
 * Tests of scripts/panel-screenshots.mjs that need no Chromium:
 *
 *   node --test scripts/
 *
 * The screenshots themselves are checked by running the harness (see
 * contracts/panel/README.md, "Screenshots").
 */

import assert from 'node:assert/strict';
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { after, before, describe, it } from 'node:test';
import { fileURLToPath } from 'node:url';

import { checkClient, compareDirectories, comparePng, decodePng, encodePng, startMock, totp } from './panel-screenshots.mjs';

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const seed = JSON.parse(readFileSync(join(ROOT, 'contracts', 'panel', 'seed.json'), 'utf8'));

function image(width, height, rgba) {
  const pixels = Buffer.alloc(width * height * 4);
  for (let i = 0; i < width * height; i++) {
    pixels.set(rgba, i * 4);
  }
  return { width, height, pixels };
}

function quietly(run) {
  const log = console.log;
  const lines = [];
  console.log = (line) => lines.push(String(line));
  try {
    return { result: run(), lines };
  } finally {
    console.log = log;
  }
}

describe('PNG', () => {
  it('decodes what it encodes', () => {
    const original = image(3, 2, [10, 20, 30, 255]);
    original.pixels.set([200, 100, 50, 128], 4);

    const decoded = decodePng(encodePng(original));

    assert.equal(decoded.width, 3);
    assert.equal(decoded.height, 2);
    assert.deepEqual(decoded.pixels, original.pixels);
  });

  it('compares outside the regions only, and counts a taller page as different', () => {
    const baseline = image(4, 4, [255, 255, 255, 255]);
    const actual = image(4, 5, [255, 255, 255, 255]);
    actual.pixels.set([0, 0, 0, 255], (1 * 4 + 1) * 4);

    const plain = comparePng(baseline, actual, []);
    assert.equal(plain.differing, 1 + 4);
    assert.equal(plain.sizeMatches, false);

    const masked = comparePng(baseline, actual, [{ x: 0, y: 1, width: 4 }]);
    assert.equal(masked.differing, 0);
  });
});

describe('compareDirectories', () => {
  let baselines;
  let shots;

  before(() => {
    baselines = mkdtempSync(join(tmpdir(), 'panel-screenshots-test-'));
    shots = mkdtempSync(join(tmpdir(), 'panel-screenshots-test-'));
  });

  after(() => {
    rmSync(baselines, { recursive: true, force: true });
    rmSync(shots, { recursive: true, force: true });
  });

  const options = () => ({ baseline: baselines, threshold: 0, fuzzy: false });

  it('passes equal screenshots', () => {
    writeFileSync(join(baselines, 'Login.png'), encodePng(image(2, 2, [1, 2, 3, 255])));
    writeFileSync(join(shots, 'Login.png'), encodePng(image(2, 2, [1, 2, 3, 255])));

    assert.equal(quietly(() => compareDirectories(shots, ['Login.png'], options())).result, 0);
  });

  it('fails a screenshot the allow-list leaves out whole when the run did not take it', () => {
    writeFileSync(join(baselines, 'System.png'), encodePng(image(2, 2, [1, 2, 3, 255])));

    const { result, lines } = quietly(() => compareDirectories(shots, ['System.png'], options()));

    assert.equal(result, 1);
    assert.match(lines[0], /^FAIL {2}System\.png {2}missing in /);
  });

  it('skips that screenshot when the run took it', () => {
    writeFileSync(join(shots, 'System.png'), encodePng(image(2, 2, [200, 2, 3, 255])));

    const { result, lines } = quietly(() => compareDirectories(shots, ['System.png'], options()));

    assert.equal(result, 0);
    assert.match(lines[0], /^skip {2}System\.png/);
  });

  it('fails a missing baseline instead of throwing', () => {
    writeFileSync(join(shots, 'Rules.png'), encodePng(image(2, 2, [1, 2, 3, 255])));

    const { result, lines } = quietly(() => compareDirectories(shots, ['Rules.png'], options()));

    assert.equal(result, 1);
    assert.match(lines[0], /^FAIL {2}Rules\.png {2}missing in the baselines/);
  });

  it('fails a different screenshot and writes its diff', () => {
    writeFileSync(join(shots, 'Login.png'), encodePng(image(2, 2, [200, 2, 3, 255])));

    const { result } = quietly(() => compareDirectories(shots, ['Login.png'], options()));

    assert.equal(result, 1);
    assert.equal(decodePng(readFileSync(join(shots, 'diff', 'Login.png'))).width, 2);
  });
});

describe('the mock', () => {
  let mock;
  const base = () => `http://127.0.0.1:${mock.port}/shieldon`;

  before(async () => {
    mock = await startMock(join(ROOT, 'public'));
  });

  after(() => mock.server.close());

  it('has no cases that answer one request differently', () => {
    assert.deepEqual(mock.conflicts, []);
  });

  it('answers a case\'s request from the seed\'s client without a miss', async () => {
    const response = await fetch(`${base()}/api/auth/session`, { headers: { 'user-agent': seed.client.user_agent, accept: 'application/json' } });

    assert.equal(response.status, 200);
    assert.deepEqual(mock.misses, []);
  });

  it('counts a request with another User-Agent as a miss', async () => {
    await fetch(`${base()}/api/auth/session`, { headers: { 'user-agent': 'HeadlessChrome/1.0', accept: 'application/json' } });

    assert.equal(mock.misses.length, 1);
    assert.match(mock.misses[0], /User-Agent "HeadlessChrome\/1\.0", not seed\.json's client\.user_agent "ShieldonContract\/1\.0"/);
  });

  it('signs in with the code of ada\'s secret at the seed\'s now', () => {
    const ada = seed.users.find((user) => user.username === 'ada');

    assert.equal(mock.code, totp(ada.two_factor.secret, Date.parse(seed.now) / 1000));
  });
});

describe('checkClient', () => {
  const tab = (entry) => ({ evaluate: async () => entry });
  const login = { id: 28, event: 'session.login', ip: seed.client.ip, user_agent: seed.client.user_agent };

  it('accepts a sign-in recorded as the seed\'s client', async () => {
    assert.equal(await checkClient(tab(login), seed.client), null);
  });

  it('names the address and User-Agent the server recorded instead', async () => {
    const message = await checkClient(tab({ ...login, ip: '172.17.0.1', user_agent: 'Mozilla/5.0 HeadlessChrome/159.0' }), seed.client);

    assert.match(message, /from 172\.17\.0\.1 with User-Agent "Mozilla\/5\.0 HeadlessChrome\/159\.0", not seed\.json's client \(127\.0\.0\.1, "ShieldonContract\/1\.0"\)/);
  });

  it('fails when the newest audit entry is not the sign-in', async () => {
    assert.match(await checkClient(tab({ status: 403 }), seed.client), /not the sign-in/);
    assert.match(await checkClient(tab(null), seed.client), /not the sign-in/);
  });
});
