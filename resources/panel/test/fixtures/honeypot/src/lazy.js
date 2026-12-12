// A chunk loaded on demand.
import { record, total } from './shared.js';

const steps = ['marker-lazy-start', 'Ωmega', 'marker-lazy-middle'];

export function run(from) {
  record(`lazy ${from} ${total(steps.map((step) => step.length))}`);

  return import('./extra.js').then(() => steps.length);
}

record(`lazy loaded ${steps.join('|')} marker-lazy-end`);
