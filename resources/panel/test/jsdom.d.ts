// The little of jsdom's API the proof-of-work tests use (jsdom ships no
// types of its own, and the panel does not need @types/jsdom otherwise).
declare module 'jsdom' {
  export class JSDOM {
    constructor(html: string, options?: { runScripts?: 'dangerously' | 'outside-only' });
    readonly window: Window & typeof globalThis;
  }
}
