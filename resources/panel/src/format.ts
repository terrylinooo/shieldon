/**
 * Dates and durations in the reader's language and time zone.
 */
export function formatDateTime(iso: string | null, tag: string): string | null {
  if (iso === null) {
    return null;
  }

  return new Intl.DateTimeFormat(tag, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(iso));
}

export function formatDate(iso: string, tag: string): string {
  return new Intl.DateTimeFormat(tag, { month: 'short', day: 'numeric' }).format(new Date(iso));
}

export function formatNumber(value: number, tag: string): string {
  return new Intl.NumberFormat(tag).format(value);
}

/**
 * A number of seconds in the largest unit that fits, such as "1 hour" or
 * "90 minutes".
 */
export function formatSeconds(seconds: number, tag: string): string {
  const units: [Intl.NumberFormatOptions['unit'], number][] = [
    ['day', 86_400],
    ['hour', 3_600],
    ['minute', 60],
  ];

  for (const [unit, size] of units) {
    if (seconds >= size && seconds % size === 0) {
      return new Intl.NumberFormat(tag, { style: 'unit', unit, unitDisplay: 'long' }).format(seconds / size);
    }
  }

  return new Intl.NumberFormat(tag, { style: 'unit', unit: 'second', unitDisplay: 'long' }).format(seconds);
}

/**
 * A datetime-local input's value ("2026-12-01T08:30") as an ISO 8601 time
 * with the reader's offset, as the API expects; empty stays undefined.
 */
export function localInputToIso(value: string): string | undefined {
  if (value === '') {
    return undefined;
  }

  const date = new Date(value);

  return Number.isNaN(date.getTime()) ? undefined : date.toISOString();
}
