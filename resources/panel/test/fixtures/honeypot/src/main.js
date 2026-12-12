// The entry: it logs what it does, so a test can see that the decoys change nothing.
import './style.css';
import { record, total } from './shared.js';

const greeting = 'héllo 漢字 😀 marker-main-start';

export function greet(name) {
  return record(`${greeting} ${name}`);
}

greet('main');

const values = [1, 2, 3, 4].map((value) => value * total([value, 'marker-main-middle'.length]));
record(`values ${values.join(',')}`);

export const done = import('./lazy.js').then((lazy) => lazy.run('marker-main-end'));
