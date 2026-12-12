// @ts-check
/*
 * Shieldon honeypot: a Vite plugin that hides the decoy URLs of the trap
 * file in the scripts a build makes.
 *
 * `php artisan shieldon:honeypot generate` writes the trap file
 * (shieldon-honeypot.json, committed with the app). At build time this
 * plugin reads it and adds code that names each trap to the JavaScript
 * chunks: endpoint maps, route tables and request helpers that look like
 * the rest of the bundle but are never called, so nothing runs and no
 * request is made. Scanners that pull endpoints out of scripts find the
 * paths; Shieldon bans whoever requests one.
 *
 *     // vite.config.js
 *     import honeypot from './vendor/shieldon/shieldon/resources/vite/honeypot.js';
 *
 *     export default defineConfig({
 *         plugins: [laravel({ ... }), honeypot()],
 *     });
 *
 * Where the decoys go: the first, the middle and the last JavaScript chunk
 * (entries first, then by file name), and in each, the start (after the
 * directive prologue and the leading imports), the middle (after the
 * top-level statement that ends nearest the middle, found with the
 * bundler's own parser) and the end (after the last statement, before a
 * source map comment). The traps are dealt over those places, so each
 * trap appears once. A chunk of a single statement, such as an IIFE
 * bundle, has no middle.
 *
 * It runs in generateBundle, after minification, so no minifier or tree
 * shaking can drop a decoy, and only for `vite build` of code for the
 * browser: a server (SSR) bundle gets no decoy. It changes the chunks'
 * code there, so list it before any plugin that hashes or lists the
 * built files in its own generateBundle (subresource integrity, a PWA's
 * precache manifest): one that ran first would record the code without
 * the decoys. The same trap file
 * builds the same code, and a new trap file changes the chunks' hashes, so
 * browsers and CDNs fetch the new code. Source maps stay correct: the
 * mappings after each decoy are moved by its length, in the chunk's map,
 * in the .map file emitted for it and in an inline map. Directives,
 * shebangs, imports and exports stay where they are, and CSS and other
 * assets are not touched. In an ES module the decoys are top-level
 * constants under names no code of the chunk uses; in any other format
 * they sit in a block, so they never become globals.
 *
 * No dependency: Node's own modules and the bundler's parser only.
 */
import { createHash } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';

/**
 * @typedef {'start' | 'middle' | 'end'} Position
 *
 * @typedef {object} Trap
 * @property {string} path The decoy path, from the site's root.
 * @property {string} family The keyword it was made for, such as "paypal".
 * @property {string} name A camelCase name for it, such as "checkoutPaypalCapture".
 *
 * The parts of Vite's (Rollup's and Rolldown's) types the plugin uses,
 * written out, so it needs nothing installed to be checked.
 *
 * @typedef {object} OutputChunk
 * @property {'chunk'} type
 * @property {string} fileName
 * @property {string} name
 * @property {boolean} isEntry
 * @property {string} code
 * @property {{ mappings: string } | null} map
 * @property {string | null} [sourcemapFileName]
 *
 * @typedef {object} OutputAsset
 * @property {'asset'} type
 * @property {string} fileName
 * @property {string | Uint8Array} source
 *
 * @typedef {Record<string, OutputChunk | OutputAsset>} OutputBundle
 *
 * @typedef {object} PluginContext
 * @property {(code: string) => unknown} parse
 * @property {(message: string) => void} warn
 * @property {(message: string) => never} error
 * @property {(id: string) => void} addWatchFile
 * @property {{ config: { consumer: string } }} [environment] The environment being built (Vite 6 and later).
 *
 * @typedef {object} Plugin
 * @property {string} name
 * @property {'post'} [enforce]
 * @property {'build'} [apply]
 * @property {(config: { root: string, configFile?: string | undefined, build: { ssr: boolean | string } }) => void} [configResolved]
 * @property {(this: PluginContext) => void} [buildStart]
 * @property {() => string} [augmentChunkHash]
 * @property {(this: PluginContext, output: { format?: string }, bundle: OutputBundle) => void} [generateBundle]
 *
 * @typedef {object} HoneypotOptions
 * @property {string} [file] The trap file, from the directory of the Vite config; "shieldon-honeypot.json" by default.
 * @property {Position[]} [positions] Where in a chunk decoys may go; all three by default.
 * @property {(chunk: OutputChunk) => boolean} [chunks] Which JavaScript chunks may carry decoys; all by default.
 * @property {string} [base] The path an app served from a subdirectory is at, such as "/shop", put before each trap; none by default.
 * @property {'warn' | 'error' | 'ignore'} [missing] What a build without the trap file does: warn and add nothing (the default), fail, or add nothing quietly.
 * @property {boolean} [enabled] False adds nothing.
 *
 * @typedef {{ offset: number, text: string }} Piece Text to insert at an offset of a chunk's code.
 * @typedef {{ start: number, end: number, type: string, directive?: unknown }} Statement
 * @typedef {{ chunk: OutputChunk, offset: number, traps: Trap[] }} Slot
 */

/** The version of the trap file this plugin reads (TrapSet::VERSION). */
export const VERSION = 1;

/** Trap::PATH, Trap::MAX_PATH, Trap::FAMILY, Trap::NAME and TrapSet::MAX_TRAPS. */
const PATH = /^(?:\/[A-Za-z0-9_][A-Za-z0-9._~-]*){2,12}$/;
const MAX_PATH = 200;
const FAMILY = /^[a-z0-9][a-z0-9-]{0,31}$/;
const NAME = /^[A-Za-z_$][A-Za-z0-9_$]{0,63}$/;
const MAX_TRAPS = 500;
/** TrapSet::MAX_DEPTH and TrapSet::GENERATED_AT. */
const MAX_DEPTH = 8;
const GENERATED_AT = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/;

/** @type {Position[]} */
const POSITIONS = ['start', 'middle', 'end'];

/** An inline source map at the end of a chunk. */
const INLINE_MAP = /(\/\/# sourceMappingURL=data:application\/json;(?:charset=utf-8;)?base64,)([A-Za-z0-9+/=]+)(\s*)$/;

const BASE64 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/';

/**
 * @param {HoneypotOptions} [options]
 * @returns {Plugin}
 */
export default function honeypot(options = {}) {
  const positions = options.positions ?? POSITIONS;
  const accept = options.chunks ?? (() => true);
  const missing = options.missing ?? 'warn';
  const base = options.base ?? '';

  if (!/^(?:\/[A-Za-z0-9._~-]+)*$/.test(base)) {
    throw new Error(`shieldon honeypot: "${base}" is not a base path: use one such as "/shop", or none.`);
  }

  for (const position of positions) {
    if (!POSITIONS.includes(position)) {
      throw new Error(`shieldon honeypot: "${String(position)}" is not a position: use start, middle or end.`);
    }
  }

  if (options.enabled === false) {
    return { name: 'shieldon-honeypot' };
  }

  let root = process.cwd();
  let ssr = false;
  /** @type {Trap[]} */
  let traps = [];
  let fingerprint = '';

  return {
    name: 'shieldon-honeypot',
    enforce: 'post',
    apply: 'build',

    configResolved(config) {
      root = config.configFile === undefined ? config.root : dirname(config.configFile);
      ssr = config.build.ssr !== false;
    },

    buildStart() {
      const file = resolve(root, options.file ?? 'shieldon-honeypot.json');
      traps = [];
      fingerprint = '';
      let json;

      try {
        json = readFileSync(file, 'utf8');
      } catch {
        const message = `shieldon honeypot: ${file} is missing, so no decoy is added. Run "php artisan shieldon:honeypot generate".`;

        if (missing === 'error') {
          this.error(message);
        }

        if (missing === 'warn') {
          this.warn(message);
        }

        return;
      }

      this.addWatchFile(file);

      try {
        traps = readTraps(json).map((trap) => ({ ...trap, path: base + trap.path }));
      } catch (error) {
        this.error(`shieldon honeypot: ${file} cannot be used: ${/** @type {Error} */ (error).message}`);
      }

      fingerprint = createHash('sha256').update(json).digest('hex').slice(0, 16);
    },

    augmentChunkHash() {
      return fingerprint;
    },

    generateBundle(output, bundle) {
      // A server bundle never reaches a browser: Vite 6 and later name the environment, Vite 5 sets build.ssr.
      const server = this.environment === undefined ? ssr : this.environment.config.consumer === 'server';

      if (traps.length === 0 || server) {
        return;
      }

      const slots = slotsIn(
        chunksOf(bundle, accept).map((chunk) => ({
          chunk,
          places: placesIn(/** @type {{ body: Statement[] }} */ (this.parse(chunk.code)), positions),
        })),
      );

      if (slots.length === 0) {
        this.warn('shieldon honeypot: no JavaScript chunk has a place for a decoy, so none is added.');

        return;
      }

      traps.forEach((trap, index) => {
        /** @type {Slot} */ (slots[index % slots.length]).traps.push(trap);
      });

      const module = output.format === 'es';

      for (const chunk of new Set(slots.map((slot) => slot.chunk))) {
        const random = generator(`${fingerprint}:${chunk.name}`);
        /** @type {Set<string>} */
        const taken = new Set();
        const pieces = slots
          .filter((slot) => slot.chunk === chunk && slot.traps.length > 0)
          .sort((a, b) => a.offset - b.offset)
          .map((slot) => ({ offset: slot.offset, text: joint(chunk.code, slot.offset) + decoy(slot.traps, chunk.code, taken, random, module) }));

        decorate(chunk, pieces, bundle);
      }
    },
  };
}

/**
 * The traps of a trap file, checked as TrapSet::fromJson() checks them.
 *
 * @param {string} json
 * @returns {Trap[]}
 */
export function readTraps(json) {
  /** @type {unknown} */
  const parsed = JSON.parse(json);

  if (depth(parsed) > MAX_DEPTH) {
    throw new Error(`it nests deeper than ${MAX_DEPTH} levels.`);
  }

  /** @type {{ version?: unknown, generated_at?: unknown, traps?: unknown }} */
  const data = Object(parsed);
  const { traps } = data;

  if (data.version !== VERSION || !Array.isArray(traps) || traps.length === 0 || traps.length > MAX_TRAPS) {
    throw new Error(`it must be an object with "version": ${VERSION} and a list of 1 to ${MAX_TRAPS} "traps".`);
  }

  if (typeof data.generated_at !== 'string' || !GENERATED_AT.test(data.generated_at) || Number.isNaN(Date.parse(data.generated_at))) {
    throw new Error('it needs "generated_at", a date and time such as "2026-12-13T08:00:00+00:00".');
  }

  const seen = new Set();

  return traps.map((/** @type {unknown} */ entry, /** @type {number} */ index) => {
    /** @type {{ path?: unknown, family?: unknown, name?: unknown }} */
    const { path, family, name } = Object(entry);

    if (typeof path !== 'string' || !PATH.test(path) || path.length > MAX_PATH || typeof family !== 'string' || !FAMILY.test(family) || typeof name !== 'string' || !NAME.test(name)) {
      throw new Error(`trap ${index + 1} needs a "path", a "family" and a "name" as shieldon:honeypot writes them.`);
    }

    if (seen.has(path.toLowerCase())) {
      throw new Error(`the trap "${path}" is listed twice.`);
    }

    seen.add(path.toLowerCase());

    return { path, family, name };
  });
}

/**
 * How deep a parsed JSON value nests, as PHP's json_decode() counts it:
 * a scalar is 1, an array or object one more than its deepest member,
 * and at least 2.
 *
 * @param {unknown} value
 * @returns {number}
 */
function depth(value) {
  if (value === null || typeof value !== 'object') {
    return 1;
  }

  return 1 + Math.max(1, ...Object.values(value).map(depth));
}

/**
 * The chunks that may carry decoys: the first, the middle and the last
 * JavaScript chunk $accept takes, entries first, then by file name.
 *
 * @param {OutputBundle} bundle
 * @param {(chunk: OutputChunk) => boolean} accept
 * @returns {OutputChunk[]}
 */
function chunksOf(bundle, accept) {
  /** @type {OutputChunk[]} */
  const chunks = [];

  for (const item of Object.values(bundle)) {
    if (item.type === 'chunk' && /\.[cm]?js$/.test(item.fileName) && accept(item)) {
      chunks.push(item);
    }
  }

  chunks.sort((a, b) => Number(b.isEntry) - Number(a.isEntry) || (a.fileName < b.fileName ? -1 : 1));

  return [...new Set([chunks[0], chunks[Math.floor((chunks.length - 1) / 2)], chunks[chunks.length - 1]])].filter(
    (chunk) => chunk !== undefined,
  );
}

/**
 * Where a decoy may go in a parsed chunk, as offsets in its code: the
 * start (where the first statement that is no directive or import
 * begins), the middle (after the top-level statement that ends nearest
 * the middle, before the last statement) and the end (after the last
 * statement). Only the positions in $positions are given.
 *
 * @param {{ body: Statement[] }} program
 * @param {Position[]} positions
 * @returns {Partial<Record<Position, number>>}
 */
function placesIn(program, positions) {
  const statements = program.body.filter((node) => node.directive === undefined && node.type !== 'ImportDeclaration');
  const first = statements[0];
  const last = statements[statements.length - 1];

  if (first === undefined || last === undefined) {
    return {};
  }

  const halfway = (first.start + last.end) / 2;
  /** @type {Partial<Record<Position, number>>} */
  const places = { start: first.start, end: last.end };

  for (const node of statements.slice(0, -1)) {
    if (places.middle === undefined || Math.abs(node.end - halfway) < Math.abs(places.middle - halfway)) {
      places.middle = node.end;
    }
  }

  return Object.fromEntries(POSITIONS.filter((position) => position in places && positions.includes(position)).map((position) => [position, places[position]]));
}

/**
 * The places decoys go, in the order traps are dealt to them: the first
 * chunk's start, the second's middle, the third's end, then round again
 * with each chunk's next position, so a few traps spread as wide as many.
 *
 * @param {{ chunk: OutputChunk, places: Partial<Record<Position, number>> }[]} chunks
 * @returns {Slot[]}
 */
function slotsIn(chunks) {
  /** @type {Slot[]} */
  const slots = [];

  for (let round = 0; round < POSITIONS.length; round++) {
    chunks.forEach(({ chunk, places }, index) => {
      const offset = places[/** @type {Position} */ (POSITIONS[(index + round) % POSITIONS.length])];

      if (offset !== undefined) {
        slots.push({ chunk, offset, traps: [] });
      }
    });
  }

  return slots;
}

/**
 * What goes before a decoy at $offset: nothing at the start of the code,
 * after a ";" or at the start of a line (a decoy starts with "const" or
 * "{", which cannot carry on the line before, so it ends there), and a ";"
 * after anything else, to end a statement that left its own off.
 *
 * @param {string} code
 * @param {number} offset
 * @returns {string}
 */
function joint(code, offset) {
  return offset === 0 || code[offset - 1] === ';' || code[offset - 1] === '\n' ? '' : ';';
}

/**
 * The code of one decoy, naming each of $traps: an endpoint map, a route
 * table or request helpers, none of it run. Outside an ES module it is a
 * block, so its names stay inside.
 *
 * @param {Trap[]} traps
 * @param {string} code The chunk's code, which the names must not appear in.
 * @param {Set<string>} taken The names this chunk's decoys took already.
 * @param {() => number} random
 * @param {boolean} module
 * @returns {string}
 */
function decoy(traps, code, taken, random, module) {
  const family = camel(/** @type {Trap} */ (traps[0]).family);
  const method = () => (random() < 0.7 ? 'POST' : 'GET');
  const shape = Math.floor(random() * 3);
  let statements;

  if (shape === 0) {
    /** @type {Set<string>} */
    const keys = new Set();
    const entries = traps.map((trap) => `${name(trap.name, '', keys)}:${JSON.stringify(trap.path)}`);
    statements = `const ${name(`${family}Endpoints`, code, taken)}=Object.freeze({${entries.join(',')}});`;
  } else if (shape === 1) {
    const routes = traps.map((trap) => `{path:${JSON.stringify(trap.path)},method:"${method()}",auth:!0}`);
    statements = `const ${name(`${family}Routes`, code, taken)}=[${routes.join(',')}];`;
  } else {
    statements = traps
      .map(
        (trap) =>
          `const ${name(`${trap.name}Request`, code, taken)}=(e,t={})=>fetch(${JSON.stringify(trap.path)},{method:"${method()}",credentials:"same-origin",headers:{"Content-Type":"application/json",Accept:"application/json"},body:JSON.stringify(e),...t}).then(r=>{if(!r.ok)throw new Error(r.statusText);return r.json()});`,
      )
      .join('');
  }

  return module ? statements : `{${statements}}`;
}

/**
 * Insert $pieces, in ascending order of offset, into the chunk's code and
 * move its source map to match: the chunk's map, the .map file emitted
 * for it and an inline map at the end of its code.
 *
 * @param {OutputChunk} chunk
 * @param {Piece[]} pieces
 * @param {OutputBundle} bundle
 */
function decorate(chunk, pieces, bundle) {
  const original = chunk.code;
  let code = original;

  for (const piece of [...pieces].reverse()) {
    code = code.slice(0, piece.offset) + piece.text + code.slice(piece.offset);
  }

  const map = chunk.map;

  if (map !== null) {
    const mappings = shiftMappings(map.mappings, original, pieces);
    map.mappings = mappings;
    const file = bundle[chunk.sourcemapFileName ?? `${chunk.fileName}.map`];

    if (file?.type === 'asset') {
      file.source = JSON.stringify({ ...JSON.parse(String(file.source)), mappings });
    }

    code = code.replace(INLINE_MAP, (/** @type {string} */ _, /** @type {string} */ prefix, /** @type {string} */ data, /** @type {string} */ space) => {
      const inline = JSON.parse(Buffer.from(data, 'base64').toString('utf8'));

      return `${prefix}${Buffer.from(JSON.stringify({ ...inline, mappings })).toString('base64')}${space}`;
    });
  }

  chunk.code = code;
}

/**
 * Source map mappings of $code with every generated position at or after
 * each piece's offset moved past its text, as if the pieces were inserted.
 * Columns count UTF-16 code units, as JavaScript strings and source maps do.
 *
 * @param {string} mappings
 * @param {string} code The code the mappings are of, without the pieces.
 * @param {Piece[]} pieces
 * @returns {string}
 */
function shiftMappings(mappings, code, pieces) {
  const lines = decodeMappings(mappings);

  // From the last piece back, so each offset still points into the code it was taken from.
  for (const piece of [...pieces].sort((a, b) => b.offset - a.offset)) {
    const before = code.slice(0, piece.offset).split('\n');
    const line = before.length - 1;
    const segments = lines[line];

    if (segments === undefined) {
      continue;
    }

    const column = /** @type {string} */ (before[line]).length;
    const added = piece.text.split('\n');
    const tail = /** @type {string} */ (added[added.length - 1]).length;
    const kept = segments.filter((segment) => /** @type {number} */ (segment[0]) < column);
    const moved = segments
      .filter((segment) => /** @type {number} */ (segment[0]) >= column)
      .map(([generated, ...rest]) => [/** @type {number} */ (generated) + tail - (added.length > 1 ? column : 0), ...rest]);

    lines.splice(line, 1, ...(added.length === 1 ? [[...kept, ...moved]] : [kept, ...added.slice(1, -1).map(() => []), moved]));
  }

  return encodeMappings(lines);
}

/**
 * Source map mappings as segments of absolute values, line by line.
 *
 * @param {string} mappings
 * @returns {number[][][]}
 */
function decodeMappings(mappings) {
  const state = [0, 0, 0, 0, 0];

  return mappings.split(';').map((line) => {
    state[0] = 0;

    return line
      .split(',')
      .filter((text) => text !== '')
      .map((text) => {
        /** @type {number[]} */
        const segment = [];
        let shift = 0;
        let value = 0;

        for (const character of text) {
          const digit = BASE64.indexOf(character);

          if (digit === -1 || segment.length === 5) {
            throw new Error(`"${text}" is not a source map segment.`);
          }

          value += (digit & 31) * 2 ** shift;
          shift += 5;

          if ((digit & 32) === 0) {
            const index = segment.length;
            state[index] = /** @type {number} */ (state[index]) + (value % 2 === 1 ? -(value - 1) / 2 : value / 2);
            segment.push(/** @type {number} */ (state[index]));
            shift = 0;
            value = 0;
          }
        }

        return segment;
      });
  });
}

/**
 * The mappings decodeMappings() reads.
 *
 * @param {number[][][]} lines
 * @returns {string}
 */
function encodeMappings(lines) {
  const state = [0, 0, 0, 0, 0];

  return lines
    .map((segments) => {
      state[0] = 0;

      return segments
        .map((segment) =>
          segment
            .map((value, index) => {
              const delta = value - /** @type {number} */ (state[index]);
              state[index] = value;
              let vlq = delta < 0 ? -delta * 2 + 1 : delta * 2;
              let text = '';

              do {
                const digit = vlq % 32;
                vlq = Math.floor(vlq / 32);
                text += BASE64[vlq > 0 ? digit + 32 : digit];
              } while (vlq > 0);

              return text;
            })
            .join(''),
        )
        .join(',');
    })
    .join(';');
}

/**
 * A name $code does not use and $taken does not have: $base, or $base
 * with a number.
 *
 * @param {string} base
 * @param {string} code
 * @param {Set<string>} taken
 * @returns {string}
 */
function name(base, code, taken) {
  let candidate = base;

  for (let count = 2; taken.has(candidate) || new RegExp(`(?<![\\w$])${candidate.replaceAll('$', '\\$')}(?![\\w$])`).test(code); count++) {
    candidate = `${base}${count}`;
  }

  taken.add(candidate);

  return candidate;
}

/**
 * "apple-pay" as "applePay", and "3ds" as "endpoint3ds", so it can start a name.
 *
 * @param {string} family
 * @returns {string}
 */
function camel(family) {
  const text = family.toLowerCase().replace(/[^a-z0-9]+([a-z0-9]?)/g, (_, /** @type {string} */ letter) => letter.toUpperCase());

  return /^[a-z]/.test(text) ? text : `endpoint${text}`;
}

/**
 * A repeatable random number generator (mulberry32) seeded from $seed.
 *
 * @param {string} seed
 * @returns {() => number}
 */
function generator(seed) {
  let state = createHash('sha256').update(seed).digest().readUInt32LE(0);

  return () => {
    state = (state + 0x6d2b79f5) | 0;
    let t = Math.imul(state ^ (state >>> 15), 1 | state);
    t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;

    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
}

/**
 * The plugin's parts, for its tests. Not part of its API: they may change
 * in any release.
 */
export const internals = Object.freeze({ chunksOf, placesIn, slotsIn, joint, decoy, decorate, shiftMappings, decodeMappings, encodeMappings });
