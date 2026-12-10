import { describe, expect, it } from 'vitest';
import { formatSeconds, localInputToIso } from '../src/format';

describe('formatSeconds', () => {
  it('uses the largest unit that divides the duration', () => {
    expect(formatSeconds(172_800, 'en')).toBe('2 days');
    expect(formatSeconds(5_400, 'en')).toBe('90 minutes');
    expect(formatSeconds(45, 'en')).toBe('45 seconds');
    expect(formatSeconds(90, 'en')).toBe('90 seconds');
  });
});

describe('localInputToIso', () => {
  it('leaves an empty or broken input out', () => {
    expect(localInputToIso('')).toBeUndefined();
    expect(localInputToIso('not a time')).toBeUndefined();
    expect(localInputToIso('2026-12-01T08:30')).toBe(new Date('2026-12-01T08:30').toISOString());
  });
});
