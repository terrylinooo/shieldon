// Code both the entry and the lazy chunk import, so it gets a chunk of its own.
export const log = (globalThis.__honeypotLog ??= []);

export function record(message) {
  log.push(message);

  return message;
}

export function total(values) {
  return values.reduce((sum, value) => sum + value, 0);
}

export const shared = record('shared ünïcode marker-shared');
