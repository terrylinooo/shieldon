// @vitest-environment node
// The Vite plugin that hides the honeypot's decoy URLs in a build
// (resources/vite/honeypot.js, shipped with the PHP package). The tests
// build test/fixtures/honeypot with Vite, with the plugin and without, and
// compare: the decoys are all there, spread out, and the only change; the
// code still runs the same; the source maps still point at the same code.
import { copyFileSync, mkdirSync, mkdtempSync, readdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import vm from 'node:vm';
import { build, createLogger, parseSync, type InlineConfig, type Plugin, type Rollup } from 'vite';
import { afterEach, describe, expect, it, onTestFinished, vi } from 'vitest';
import honeypot, { internals, readTraps } from '../../vite/honeypot.js';

const { chunksOf, decodeMappings, decorate, decoy, encodeMappings, joint, placesIn, shiftMappings, slotsIn } = internals;

declare global {
  var __honeypotLog: string[] | undefined;
}

type Output = Rollup.OutputChunk | Rollup.OutputAsset;

const fixture = fileURLToPath(new URL('./fixtures/honeypot', import.meta.url));

interface TrapEntry {
  path: string;
  family: string;
  name: string;
}

const traps = (JSON.parse(readFileSync(join(fixture, 'shieldon-honeypot.json'), 'utf8')) as { traps: TrapEntry[] }).traps;

const paths = traps.map((trap) => trap.path);

const temporary: string[] = [];

afterEach(() => {
  for (const directory of temporary.splice(0)) {
    rmSync(directory, { recursive: true, force: true });
  }

  delete globalThis.__honeypotLog;
});

function directory(): string {
  const made = mkdtempSync(join(tmpdir(), 'shieldon-honeypot-'));
  temporary.push(made);

  return made;
}

/**
 * Build the fixture (or $root) and return what the build made.
 */
async function bundle(plugins: Plugin[], options: InlineConfig['build'] = {}, root = fixture, logger = createLogger('silent')): Promise<Output[]> {
  const result = await build({
    root,
    configFile: false,
    logLevel: 'silent',
    customLogger: logger,
    plugins,
    build: {
      write: false,
      modulePreload: false,
      sourcemap: true,
      rolldownOptions: {
        input: { main: join(root, 'src/main.js') },
        // Keep the entry's exports, so a test can wait for what it does.
        preserveEntrySignatures: 'strict',
        output: { entryFileNames: '[name].js', chunkFileNames: '[name].js', assetFileNames: '[name][extname]' },
      },
      ...options,
    },
  });

  if (Array.isArray(result)) {
    return result.flatMap((item) => item.output);
  }

  if (!('output' in result)) {
    throw new Error('The build is watching.');
  }

  return result.output;
}

function chunks(output: Output[]): Rollup.OutputChunk[] {
  return output.filter((item): item is Rollup.OutputChunk => item.type === 'chunk');
}

function byName(output: Output[], fileName: string): Output {
  const found = output.find((item) => item.fileName === fileName);

  if (found === undefined) {
    throw new Error(`${fileName} was not built.`);
  }

  return found;
}

function chunk(output: Output[], fileName: string): Rollup.OutputChunk {
  return byName(output, fileName) as Rollup.OutputChunk;
}

function count(code: string, text: string): number {
  return code.split(text).length - 1;
}

interface Statement {
  start: number;
  end: number;
  type: string;
}

function program(code: string, module = true): { body: Statement[] } {
  return parseSync(module ? 'chunk.mjs' : 'chunk.cjs', code, { sourceType: module ? 'module' : 'script' }).program;
}

/**
 * The decoys of $code, as [start, end] ranges: the top-level statements
 * that name a trap, with the ";" put before them.
 */
function decoys(code: string, module = true): [number, number][] {
  const body = program(code, module).body;

  return body.flatMap((node, index): [number, number][] => {
    if (!paths.some((path) => code.slice(node.start, node.end).includes(path))) {
      return [];
    }

    const before = body[index - 1];

    return [[before?.type === 'EmptyStatement' && before.end === node.start ? before.start : node.start, node.end]];
  });
}

/**
 * $code with the decoys taken out.
 */
function withoutDecoys(code: string, module = true): string {
  return decoys(code, module).reduceRight((stripped, [start, end]) => stripped.slice(0, start) + stripped.slice(end), code);
}

/**
 * Where in the code without decoys the decoys of $code went.
 */
function insertedAt(code: string): number[] {
  let removed = 0;
  const offsets = new Set<number>();

  for (const [start, end] of decoys(code)) {
    offsets.add(start - removed);
    removed += end - start;
  }

  return [...offsets];
}

function inlineMappings(code: string): string {
  const data = /base64,([A-Za-z0-9+/=]+)\s*$/.exec(code)?.[1] ?? '';

  return (JSON.parse(Buffer.from(data, 'base64').toString('utf8')) as { mappings: string }).mappings;
}

/**
 * Every mapping of $decorated points at the same original place as the
 * one of $baseline in the same order, from the same character of code.
 */
function expectSameMappings(baseline: { code: string; mappings: string }, decorated: { code: string; mappings: string }): void {
  const characters = (code: string, mappings: string) =>
    decodeMappings(mappings).flatMap((segments, line) => segments.map(([column = 0, ...original]) => [code.split('\n')[line]?.[column], ...original]));
  const before = characters(baseline.code, baseline.mappings);
  const after = characters(decorated.code, decorated.mappings);

  expect(before.length).toBeGreaterThan(0);
  expect(after).toEqual(before);
}

/**
 * Run the ES build: write it out, import the entry and wait for its lazy chunks.
 */
async function run(output: Output[]): Promise<string[]> {
  const out = directory();

  for (const item of output) {
    writeFileSync(join(out, item.fileName), item.type === 'chunk' ? item.code : item.source);
  }

  const log: string[] = [];
  globalThis.__honeypotLog = log;
  const entry = (await import(/* @vite-ignore */ pathToFileURL(join(out, 'main.js')).href)) as { done: Promise<number> };

  expect(await entry.done).toBe(3);

  return log;
}

describe('a build of ES modules', () => {
  it('adds each trap once, at the start, the middle and the end of the first, middle and last chunk', async () => {
    const baseline = await bundle([honeypot({ enabled: false })]);
    const output = await bundle([honeypot()]);

    // The entry, then the others by name: extra, lazy, preload-helper, shared.
    expect(chunks(output).map((item) => item.fileName).sort()).toEqual(['extra.js', 'lazy.js', 'main.js', 'preload-helper.js', 'shared.js']);

    for (const path of paths) {
      expect(count(chunks(output).map((item) => item.code).join('\n'), JSON.stringify(path))).toBe(1);
    }

    for (const item of chunks(baseline)) {
      const inserted = insertedAt(chunk(output, item.fileName).code);

      if (!['main.js', 'lazy.js', 'shared.js'].includes(item.fileName)) {
        expect(inserted).toEqual([]);
        continue;
      }

      // Vite fills in its preload lists after the plugin, which can move the
      // statement nearest the middle; the middle is still between two.
      const { start = 0, end = 0 } = placesIn(program(item.code), ['start', 'end']);
      const boundaries = program(item.code).body.map((node) => node.end);

      expect(inserted).toEqual([start, expect.any(Number), end]);
      expect(inserted[1]).toBeGreaterThan(start);
      expect(inserted[1]).toBeLessThan(end);
      expect(boundaries).toContain(inserted[1]);
    }
  });

  it('changes nothing else', async () => {
    const baseline = await bundle([honeypot({ enabled: false })]);
    const output = await bundle([honeypot()]);

    for (const item of chunks(baseline)) {
      expect(withoutDecoys(chunk(output, item.fileName).code)).toBe(item.code);
    }

    expect(byName(output, 'main.css')).toMatchObject({ source: (byName(baseline, 'main.css') as Rollup.OutputAsset).source });
  });

  it('runs as it did, and never asks for a decoy', async () => {
    const fetch = vi.fn();
    vi.stubGlobal('fetch', fetch);
    onTestFinished(() => {
      vi.unstubAllGlobals();
    });

    const before = await run(await bundle([honeypot({ enabled: false })]));
    const after = await run(await bundle([honeypot()]));

    expect(after).toEqual(before);
    expect(after).toEqual(expect.arrayContaining(['extra «marker-extra»', expect.stringMatching(/^lazy marker-main-end \d+$/)]));
    expect(fetch).not.toHaveBeenCalled();
  });

  it('keeps the source maps pointing at the same code, in the chunk and in its .map file', async () => {
    const baseline = await bundle([honeypot({ enabled: false })]);
    const output = await bundle([honeypot()]);

    // preload-helper.js is Vite's own code, with no source map.
    for (const item of chunks(baseline).filter((each) => each.map !== null)) {
      const decorated = chunk(output, item.fileName);
      const file = JSON.parse(String((byName(output, `${item.fileName}.map`) as Rollup.OutputAsset).source)) as { mappings: string; sources: string[] };

      expect(file.mappings).toBe(decorated.map?.mappings);
      expect(file.sources).toEqual(item.map?.sources);
      expectSameMappings({ code: item.code, mappings: item.map?.mappings ?? '' }, { code: decorated.code, mappings: file.mappings });
    }
  });

  it('keeps an inline source map pointing at the same code', async () => {
    const baseline = await bundle([honeypot({ enabled: false })], { sourcemap: 'inline' });
    const output = await bundle([honeypot()], { sourcemap: 'inline' });

    for (const item of chunks(baseline).filter((each) => each.map !== null)) {
      const decorated = chunk(output, item.fileName).code;

      expect(decorated).toMatch(/\n\/\/# sourceMappingURL=data:application\/json;(charset=utf-8;)?base64,[A-Za-z0-9+/=]+$/);
      expectSameMappings({ code: item.code, mappings: inlineMappings(item.code) }, { code: decorated, mappings: inlineMappings(decorated) });
    }
  });

  it('builds the same code from the same trap file', async () => {
    const first = chunks(await bundle([honeypot()]));
    const second = chunks(await bundle([honeypot()]));

    expect(second.map((item) => item.code)).toEqual(first.map((item) => item.code));
  });
});

describe('a build of scripts', () => {
  it.each([['iife'], ['cjs']] as const)('wraps the decoys of a %s build in a block, after the shebang and "use strict"', async (format) => {
    const library = { entry: join(fixture, 'src/cli.js'), formats: [format], name: 'cli', fileName: () => `cli.${format}.js` };
    const options = { lib: library, rolldownOptions: {} };
    const baseline = chunk(await bundle([honeypot({ enabled: false })], options), `cli.${format}.js`).code;
    const code = chunk(await bundle([honeypot()], options), `cli.${format}.js`).code;

    expect(code).toMatch(/^#!\/usr\/bin\/env node\n"use strict";\{const /);
    expect(withoutDecoys(code, false)).toBe(baseline);

    for (const path of paths) {
      expect(count(code, JSON.stringify(path))).toBe(1);
    }

    // Run as a script: no decoy becomes a global.
    const context = vm.createContext({});
    vm.runInContext(code, context);

    expect(Object.keys(context)).toEqual(['__honeypotLog']);
    expect((context as { __honeypotLog: string[] }).__honeypotLog).toEqual(['MARKER-CLI-START', 'ÇÀ', 'MARKER-CLI-END']);
  });

  it('puts the decoys of a chunk of one statement at its start and end', () => {
    expect(placesIn({ body: [{ type: 'ExpressionStatement', start: 13, end: 90 }] }, ['start', 'middle', 'end'])).toEqual({ start: 13, end: 90 });
  });
});

describe('a server bundle', () => {
  it('gets no decoy', async () => {
    const baseline = await bundle([honeypot({ enabled: false })], { ssr: join(fixture, 'src/shared.js'), rolldownOptions: {} });
    const output = await bundle([honeypot()], { ssr: join(fixture, 'src/shared.js'), rolldownOptions: {} });

    expect(chunks(output).map((item) => item.code)).toEqual(chunks(baseline).map((item) => item.code));
  });

  it('is told by build.ssr where Vite names no environment (Vite 5)', () => {
    const context = { parse: vi.fn(() => ({ body: [{ type: 'ExpressionStatement', start: 0, end: 4 }] })), warn: vi.fn(), addWatchFile: vi.fn(), error: vi.fn<(message: string) => never>() };
    const code = (ssr: boolean | string) => {
      const plugin = honeypot();
      const item = { type: 'chunk', fileName: 'a.js', name: 'a', isEntry: true, code: 'a();', map: null } as const;
      plugin.configResolved?.({ root: fixture, build: { ssr } });
      plugin.buildStart?.call(context);
      plugin.generateBundle?.call(context, { format: 'es' }, { 'a.js': { ...item } });

      return context.parse.mock.calls.length;
    };

    expect(code('src/entry-server.js')).toBe(0);
    expect(code(false)).toBe(1);
  });
});

describe('a new trap file', () => {
  function copy(): string {
    const root = directory();
    mkdirSync(join(root, 'src'));

    for (const file of readdirSync(join(fixture, 'src'))) {
      copyFileSync(join(fixture, 'src', file), join(root, 'src', file));
    }

    return root;
  }

  it('changes the hashes in the file names, and is read from the option', async () => {
    const root = copy();
    const hashed = { rolldownOptions: { input: { main: join(root, 'src/main.js') } } };
    const names = async () => chunks(await bundle([honeypot({ file: 'traps.json' })], hashed, root)).map((item) => item.fileName).sort();

    writeFileSync(join(root, 'traps.json'), JSON.stringify({ version: 1, generated_at: '2026-12-13T08:00:00+00:00', traps: traps.slice(0, 3) }));
    const first = await names();

    expect(await names()).toEqual(first);

    writeFileSync(join(root, 'traps.json'), JSON.stringify({ version: 1, generated_at: '2026-12-13T08:00:00+00:00', traps: traps.slice(3) }));
    const second = await names();

    expect(second).toHaveLength(3);
    expect(second.filter((name) => first.includes(name))).toEqual([]);
  });
});

describe('options', () => {
  it('puts decoys only where asked', async () => {
    const baseline = await bundle([honeypot({ enabled: false })]);
    const output = await bundle([honeypot({ positions: ['end'] })]);

    for (const item of chunks(baseline)) {
      const [body = ''] = item.code.split('\n//# sourceMappingURL=');

      expect(chunk(output, item.fileName).code.startsWith(body)).toBe(true);
    }
  });

  it('puts decoys only in the chunks it is given', async () => {
    const output = await bundle([honeypot({ chunks: (item) => item.fileName === 'lazy.js' })]);

    expect(chunks(output).filter((item) => paths.some((path) => item.code.includes(path))).map((item) => item.fileName)).toEqual(['lazy.js']);
  });

  it('puts the base path of an app in a subdirectory before each trap', async () => {
    const code = chunks(await bundle([honeypot({ base: '/shop/v1.2' })])).map((item) => item.code).join('\n');

    for (const path of paths) {
      expect(count(code, JSON.stringify(`/shop/v1.2${path}`))).toBe(1);
    }
  });

  it.each([['shop'], ['/shop/'], ['/sh op']])('refuses the base path %s', (base) => {
    expect(() => honeypot({ base })).toThrow(`shieldon honeypot: "${base}" is not a base path: use one such as "/shop", or none.`);
  });

  it('adds nothing when switched off', () => {
    expect(honeypot({ enabled: false })).toEqual({ name: 'shieldon-honeypot' });
  });

  it('refuses a position it does not know', () => {
    expect(() => honeypot({ positions: ['start', 'top' as 'start'] })).toThrow('shieldon honeypot: "top" is not a position: use start, middle or end.');
  });

  it('warns, and adds nothing, when no chunk can carry a decoy', async () => {
    const logger = createLogger('silent');
    const warn = vi.spyOn(logger, 'warn');
    const baseline = await bundle([honeypot({ enabled: false })]);
    const output = await bundle([honeypot({ chunks: () => false })], {}, fixture, logger);

    expect(chunks(output).map((item) => item.code)).toEqual(chunks(baseline).map((item) => item.code));
    expect(warn.mock.calls.map(([message]) => message).join('\n')).toContain('shieldon honeypot: no JavaScript chunk has a place for a decoy, so none is added.');
  });
});

describe('the trap file', () => {
  it('warns by default when it is missing, and the build goes on without decoys', async () => {
    const logger = createLogger('silent');
    const warn = vi.spyOn(logger, 'warn');
    const output = await bundle([honeypot({ file: 'missing.json' })], {}, fixture, logger);

    expect(chunks(output).some((item) => paths.some((path) => item.code.includes(path)))).toBe(false);
    expect(warn.mock.calls.map(([message]) => message).join('\n')).toContain(
      `shieldon honeypot: ${join(fixture, 'missing.json')} is missing, so no decoy is added. Run "php artisan shieldon:honeypot generate".`,
    );
  });

  it('fails the build when it is missing, if asked to', async () => {
    await expect(bundle([honeypot({ file: 'missing.json', missing: 'error' })])).rejects.toThrow(`${join(fixture, 'missing.json')} is missing`);
  });

  it('says nothing when it is missing, if asked to', async () => {
    const logger = createLogger('silent');
    const warn = vi.spyOn(logger, 'warn');
    await bundle([honeypot({ file: 'missing.json', missing: 'ignore' })], {}, fixture, logger);

    expect(warn.mock.calls.map(([message]) => message).join('\n')).not.toContain('shieldon honeypot');
  });

  it('fails the build when it cannot be used', async () => {
    const root = directory();
    mkdirSync(join(root, 'src'));
    writeFileSync(join(root, 'src/main.js'), 'export const done = Promise.resolve(3);\n');
    writeFileSync(join(root, 'shieldon-honeypot.json'), '{"version": 2}');

    await expect(bundle([honeypot()], {}, root)).rejects.toThrow(
      `shieldon honeypot: ${join(root, 'shieldon-honeypot.json')} cannot be used: it must be an object with "version": 1 and a list of 1 to 500 "traps".`,
    );
  });

  it('is looked for next to the Vite config, or in the working directory without one', () => {
    const context = {
      parse: vi.fn(),
      warn: vi.fn(),
      addWatchFile: vi.fn(),
      error: (message: string): never => {
        throw new Error(message);
      },
    };
    const plugin = honeypot({ missing: 'error' });

    expect(() => {
      plugin.buildStart?.call(context);
    }).toThrow(`${join(process.cwd(), 'shieldon-honeypot.json')} is missing`);

    plugin.configResolved?.({ root: '/srv/app/resources', configFile: '/srv/app/vite.config.js', build: { ssr: false } });

    expect(() => {
      plugin.buildStart?.call(context);
    }).toThrow('/srv/app/shieldon-honeypot.json is missing');
  });

  const LIST = 'it must be an object with "version": 1 and a list of 1 to 500 "traps".';
  const at = '"generated_at": "2026-12-13T08:00:00+00:00"';
  const one = (trap: object) => JSON.stringify({ version: 1, generated_at: '2026-12-13T08:00:00+00:00', traps: [trap] });
  const many = (count: number) => JSON.stringify({ version: 1, generated_at: '2026-12-13T08:00:00+00:00', traps: Array.from({ length: count }, (_, index) => ({ path: `/a/b${index}`, family: 'x', name: `b${index}` })) });

  it.each([
    ['[]', LIST],
    ['null', LIST],
    [`{"version": 2, ${at}, "traps": [{"path": "/a/b", "family": "x", "name": "ab"}]}`, LIST],
    [`{"version": 1, ${at}, "traps": []}`, LIST],
    [`{"version": 1, ${at}, "traps": {}}`, LIST],
    [many(501), LIST],
    ['{"version": 1, "traps": [{"path": "/a/b", "family": "x", "name": "ab"}]}', 'it needs "generated_at", a date and time such as "2026-12-13T08:00:00+00:00".'],
    [`{"version": 1, "generated_at": "soon", "traps": [{"path": "/a/b", "family": "x", "name": "ab"}]}`, 'it needs "generated_at"'],
    // TrapSet::fromJson() refuses these too.
    [`{"version": 1, "generated_at": "now", "traps": [{"path": "/a/b", "family": "x", "name": "ab"}]}`, 'it needs "generated_at"'],
    [`{"version": 1, "generated_at": "2026-12-13", "traps": [{"path": "/a/b", "family": "x", "name": "ab"}]}`, 'it needs "generated_at"'],
    [`{"version": 1, "generated_at": "2026-12-13T08:00:00", "traps": [{"path": "/a/b", "family": "x", "name": "ab"}]}`, 'it needs "generated_at"'],
    [`{"version": 1, ${at}, "traps": [{"path": [[[[[[[1]]]]]]]}]}`, 'it nests deeper than 8 levels.'],
    [`{"version": 1, ${at}, "traps": [null]}`, 'trap 1 needs a "path", a "family" and a "name" as shieldon:honeypot writes them.'],
    [`{"version": 1, ${at}, "traps": [{"path": "/a/b", "family": "x", "name": "ab"}, {"path": "/a", "family": "x", "name": "a"}]}`, 'trap 2 needs'],
    [one({ path: `/a/${'b'.repeat(200)}`, family: 'x', name: 'ab' }), 'trap 1 needs'],
    [one({ path: '/a/b', name: 'ab' }), 'trap 1 needs'],
    [one({ path: '/a/b', family: 'Pay Pal', name: 'ab' }), 'trap 1 needs'],
    [one({ path: '/a/b', family: 'x', name: 'a-b' }), 'trap 1 needs'],
    [one({ path: '/a/b', family: 'x' }), 'trap 1 needs'],
    [
      `{"version": 1, ${at}, "traps": [{"path": "/a/b", "family": "x", "name": "ab"}, {"path": "/A/B", "family": "x", "name": "ab"}]}`,
      'the trap "/A/B" is listed twice.',
    ],
  ])('refuses %s', (json, message) => {
    expect(() => readTraps(json)).toThrow(message);
  });

  it('reads what shieldon:honeypot writes, up to 500 traps', () => {
    expect(readTraps(JSON.stringify({ version: 1, generated_at: '2026-12-13T08:00:00+00:00', traps }))).toEqual(traps);
    expect(readTraps(many(500))).toHaveLength(500);
  });

  it('reads what TrapSet::fromJson() reads: version 1.0, fractions of a second, nesting up to the limit', () => {
    const trap = { path: '/a/b', family: 'x', name: 'ab' };

    expect(readTraps(`{"version": 1.0, "generated_at": "2026-12-13T08:00:00Z", "traps": [${JSON.stringify(trap)}]}`)).toEqual([trap]);
    expect(readTraps(`{"version": 1, "generated_at": "2026-12-13T08:00:00.5+08:00", "traps": [${JSON.stringify(trap)}]}`)).toEqual([trap]);
    expect(readTraps(`{"version": 1, ${at}, "traps": [{"path": "/a/b", "family": "x", "name": "ab", "note": [[[[1]]]]}]}`)).toEqual([trap]);
    expect(readTraps(`{"version": 1, ${at}, "traps": [{"path": "/a/b", "family": "x", "name": "ab", "note": [{}]}]}`)).toEqual([trap]);
  });

  it('agrees with the server on the fixture, which TrapSet::fromJson() reads too', () => {
    expect(readTraps(readFileSync(join(fixture, 'shieldon-honeypot.json'), 'utf8'))).toEqual(traps);
  });
});

describe('the parts', () => {
  const trap = (name: string, family = 'paypal'): TrapEntry => ({ path: `/api/${name}/x`, family, name });
  const fake = (fileName: string, isEntry = false): Rollup.OutputChunk => ({ type: 'chunk', fileName, isEntry, name: fileName, code: '', map: null, sourcemapFileName: null }) as unknown as Rollup.OutputChunk;

  it('takes the first, the middle and the last JavaScript chunk, entries first', () => {
    const bundle = Object.fromEntries(
      [fake('d.js'), fake('b.mjs'), fake('a.js', true), fake('c.cjs'), fake('e.css'), fake('f.js'), { type: 'asset', fileName: 'g.js' }].map((item) => [item.fileName, item]),
    ) as unknown as Rollup.OutputBundle;

    expect(chunksOf(bundle, () => true).map((item) => item.fileName)).toEqual(['a.js', 'c.cjs', 'f.js']);
    expect(chunksOf(bundle, (item) => item.fileName < 'c').map((item) => item.fileName)).toEqual(['a.js', 'b.mjs']);
    expect(chunksOf(bundle, () => false)).toEqual([]);
  });

  it('finds no place in a chunk without statements, or of directives and imports only', () => {
    expect(placesIn({ body: [] }, ['start', 'middle', 'end'])).toEqual({});
    expect(
      placesIn(
        {
          body: [
            { type: 'ExpressionStatement', start: 0, end: 13, directive: 'use strict' },
            { type: 'ImportDeclaration', start: 13, end: 40 },
          ],
        },
        ['start', 'middle', 'end'],
      ),
    ).toEqual({});
  });

  it('puts the middle after the statement that ends nearest it', () => {
    const body = [
      { type: 'ImportDeclaration', start: 0, end: 20 },
      { type: 'VariableDeclaration', start: 20, end: 30 },
      { type: 'FunctionDeclaration', start: 30, end: 90 },
      { type: 'ExpressionStatement', start: 90, end: 100 },
      { type: 'ExportNamedDeclaration', start: 100, end: 120 },
    ];

    expect(placesIn({ body }, ['start', 'middle', 'end'])).toEqual({ start: 20, middle: 90, end: 120 });
    expect(placesIn({ body }, ['middle'])).toEqual({ middle: 90 });
  });

  it('deals the places round the chunks', () => {
    const [a, b] = [fake('a.js'), fake('b.js')];

    expect(slotsIn([{ chunk: a, places: { start: 0, middle: 5, end: 9 } }, { chunk: b, places: { start: 1, end: 7 } }]).map((slot) => [slot.chunk.fileName, slot.offset])).toEqual([
      ['a.js', 0],
      ['a.js', 5],
      ['b.js', 7],
      ['a.js', 9],
      ['b.js', 1],
    ]);
  });

  it('ends the statement before a decoy only when it needs to', () => {
    expect(joint('a=1', 0)).toBe('');
    expect(joint('a=1;b=2', 4)).toBe('');
    expect(joint('a=1\nb=2', 4)).toBe('');
    expect(joint('a=1}b=2', 4)).toBe(';');
  });

  it('writes an endpoint map, a route table or request helpers', () => {
    const random = (...values: number[]) => () => values.shift() ?? 0;
    const two = [trap('checkoutPaypal'), trap('checkoutPaypal')];

    expect(decoy(two, '', new Set(), random(0.1), true)).toBe('const paypalEndpoints=Object.freeze({checkoutPaypal:"/api/checkoutPaypal/x",checkoutPaypal2:"/api/checkoutPaypal/x"});');
    expect(decoy([trap('a', 'apple-pay')], '', new Set(), random(0.5, 0.9), false)).toBe('{const applePayRoutes=[{path:"/api/a/x",method:"GET",auth:!0}];}');
    expect(decoy([trap('a', '3ds'), trap('b', '3ds')], '', new Set(), random(0.9, 0.1, 0.8), true)).toBe(
      [
        'const aRequest=(e,t={})=>fetch("/api/a/x",{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/json",Accept:"application/json"},body:JSON.stringify(e),...t}).then(r=>{if(!r.ok)throw new Error(r.statusText);return r.json()});',
        'const bRequest=(e,t={})=>fetch("/api/b/x",{method:"GET",credentials:"same-origin",headers:{"Content-Type":"application/json",Accept:"application/json"},body:JSON.stringify(e),...t}).then(r=>{if(!r.ok)throw new Error(r.statusText);return r.json()});',
      ].join(''),
    );
    expect(decoy([trap('a', '3ds')], '', new Set(), random(0.5, 0.1), true)).toBe('const endpoint3dsRoutes=[{path:"/api/a/x",method:"POST",auth:!0}];');
  });

  it('never takes a name the chunk or another decoy uses', () => {
    const taken = new Set(['paypalEndpoints2']);
    const code = 'let paypalEndpoints=1,$paypalEndpoints3=2,paypalEndpoints4$=3;';

    expect(decoy([trap('a')], code, taken, () => 0, true)).toMatch(/^const paypalEndpoints3=/);
    // "$paypalEndpoints3" and "paypalEndpoints4$" are other names.
    expect(decoy([trap('a')], code, taken, () => 0, true)).toMatch(/^const paypalEndpoints4=/);
    expect(decoy([trap('$a$')], 'x=$a$Request', new Set(), () => 0.9, true)).toMatch(/^const \$a\$Request2=/);
  });

  it('moves the mappings after each insertion, on one line or many', () => {
    // Columns 0, 4 and 8 of line 0, and 0 of line 1, from source 0.
    const mappings = encodeMappings([[[0, 0, 0, 0], [4, 0, 0, 4], [8, 0, 0, 8, 0]], [[0, 0, 1, 0]]]);
    const code = 'aaa;bbb;ccc\nddd';

    expect(decodeMappings(shiftMappings(mappings, code, [{ offset: 4, text: 'XX' }, { offset: 8, text: 'YYY' }]))).toEqual([
      [[0, 0, 0, 0], [6, 0, 0, 4], [13, 0, 0, 8, 0]],
      [[0, 0, 1, 0]],
    ]);
    expect(decodeMappings(shiftMappings(mappings, code, [{ offset: 4, text: 'X\nYY\nZ' }]))).toEqual([
      [[0, 0, 0, 0]],
      [],
      [[1, 0, 0, 4], [5, 0, 0, 8, 0]],
      [[0, 0, 1, 0]],
    ]);
    // Past the last mapped line nothing moves.
    expect(shiftMappings('AAAA', 'a\nb', [{ offset: 3, text: 'X' }])).toBe('AAAA');
  });

  it('reads and writes the mappings of a source map', () => {
    // Columns start over on each line; the other fields carry on.
    const lines = [[[0, 0, 0, 0]], [[16, 0, 1, -1, 0]], [], [[70000], [70001, 0, 1, 2]]];

    expect(encodeMappings(lines)).toBe('AAAA;gBACDA;;g3oE,CAAG');
    expect(decodeMappings('AAAA;gBACDA;;g3oE,CAAG')).toEqual(lines);
    expect(decodeMappings('')).toEqual([[]]);
    expect(() => decodeMappings('AA!A')).toThrow('"AA!A" is not a source map segment.');
    expect(() => decodeMappings('AAAAAA')).toThrow('"AAAAAA" is not a source map segment.');
  });

  it('decorates a chunk without a source map, or whose map was not emitted', () => {
    const plain = { ...fake('a.js'), code: 'a();b();' };
    decorate(plain, [{ offset: 4, text: 'X;' }], {});

    expect(plain.code).toBe('a();X;b();');

    const mapped = { ...fake('b.js'), code: 'a();b();', map: { mappings: 'AAAA,IAAI' } } as unknown as Rollup.OutputChunk;
    decorate(mapped, [{ offset: 4, text: 'X;' }], {});

    expect(mapped.code).toBe('a();X;b();');
    expect(mapped.map?.mappings).toBe('AAAA,MAAI');
  });
});
