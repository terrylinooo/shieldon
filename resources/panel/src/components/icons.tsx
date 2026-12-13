import type { ReactNode } from 'react';

/**
 * Small line icons drawn for the panel. They are decoration: the text
 * next to each one says what it means, so they stay hidden from screen
 * readers.
 */
export type IconName =
  | 'dashboard'
  | 'rules'
  | 'logs'
  | 'settings'
  | 'components'
  | 'up'
  | 'down'
  | 'edge'
  | 'deny'
  | 'challenge'
  | 'queue'
  | 'calendar'
  | 'search'
  | 'plus'
  | 'check'
  | 'alert'
  | 'empty'
  | 'arrow'
  | 'users'
  | 'account'
  | 'key'
  | 'audit'
  | 'system'
  | 'logout'
  | 'chevrons'
  | 'chevron'
  | 'language'
  | 'docs';

const paths: Record<IconName, ReactNode> = {
  dashboard: (
    <>
      <rect x="3.5" y="3.5" width="7" height="8" rx="1.6" />
      <rect x="13.5" y="3.5" width="7" height="5" rx="1.6" />
      <rect x="3.5" y="14.5" width="7" height="6" rx="1.6" />
      <rect x="13.5" y="11.5" width="7" height="9" rx="1.6" />
    </>
  ),
  rules: (
    <>
      <path d="M4 6.5h9M17 6.5h3M4 12h3M11 12h9M4 17.5h11M19 17.5h1" />
      <circle cx="15" cy="6.5" r="2" />
      <circle cx="9" cy="12" r="2" />
      <circle cx="17" cy="17.5" r="2" />
    </>
  ),
  logs: (
    <>
      <rect x="5" y="3" width="14" height="18" rx="2.2" />
      <path d="M9 8h6M9 12h6M9 16h3.5" />
    </>
  ),
  settings: (
    <>
      <circle cx="12" cy="12" r="3" />
      <path d="M12 3.5v2.2M12 18.3v2.2M20.5 12h-2.2M5.7 12H3.5M18 6l-1.6 1.6M7.6 16.4 6 18M18 18l-1.6-1.6M7.6 7.6 6 6" />
    </>
  ),
  edge: (
    <>
      <path d="M7 18.5h10.2a3.8 3.8 0 0 0 .6-7.56A6 6 0 0 0 6.3 9.6 4.5 4.5 0 0 0 7 18.5Z" />
      <path d="m9.5 13.5 2 2 3.5-3.5" />
    </>
  ),
  deny: (
    <>
      <circle cx="12" cy="12" r="8.5" />
      <path d="m6 6 12 12" />
    </>
  ),
  challenge: (
    <>
      <path d="M12 21s7-3.3 7-9.6V5.6L12 3 5 5.6v5.8C5 17.7 12 21 12 21Z" />
      <path d="M12 8.5v4M12 15.5h.01" />
    </>
  ),
  queue: (
    <>
      <circle cx="12" cy="12" r="8.5" />
      <path d="M12 7.5V12l3 2" />
    </>
  ),
  calendar: (
    <>
      <rect x="3.5" y="5" width="17" height="15.5" rx="2" />
      <path d="M8 3v4M16 3v4M3.5 10h17" />
    </>
  ),
  search: (
    <>
      <circle cx="10.5" cy="10.5" r="6" />
      <path d="m15 15 5 5" />
    </>
  ),
  plus: <path d="M12 5v14M5 12h14" />,
  check: (
    <>
      <circle cx="12" cy="12" r="8.5" />
      <path d="m8.5 12 2.3 2.3 4.7-4.8" />
    </>
  ),
  alert: (
    <>
      <path d="M10.3 4.2 2.9 17.4A2 2 0 0 0 4.6 20.4h14.8a2 2 0 0 0 1.7-3L13.7 4.2a2 2 0 0 0-3.4 0Z" />
      <path d="M12 9.5v4M12 17h.01" />
    </>
  ),
  empty: (
    <>
      <path d="M4 13.5 6.4 5.6A2 2 0 0 1 8.3 4.2h7.4a2 2 0 0 1 1.9 1.4l2.4 7.9" />
      <path d="M4 13.5h4.5l1.5 2.5h4l1.5-2.5H20v4.3a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2Z" />
    </>
  ),
  arrow: <path d="M5 12h13M13 7l5 5-5 5" />,
  users: (
    <>
      <circle cx="9" cy="8.5" r="3.2" />
      <path d="M3.5 19.5a5.5 5.5 0 0 1 11 0" />
      <path d="M15.5 5.6a3.2 3.2 0 0 1 0 5.8M17.5 14.4a5.5 5.5 0 0 1 3 5.1" />
    </>
  ),
  account: (
    <>
      <circle cx="12" cy="12" r="8.5" />
      <circle cx="12" cy="10" r="3" />
      <path d="M6.6 18.4a6 6 0 0 1 10.8 0" />
    </>
  ),
  key: (
    <>
      <circle cx="8" cy="14" r="4" />
      <path d="m11 11 8.5-8.5M16.5 5.5l2.5 2.5M14 8l2 2" />
    </>
  ),
  audit: (
    <>
      <path d="M9 3.5h6a1 1 0 0 1 1 1v1.5H8V4.5a1 1 0 0 1 1-1Z" />
      <path d="M8 5H6.5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h11a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2H16" />
      <path d="M8.5 11h7M8.5 14.5h7M8.5 18h4" />
    </>
  ),
  system: (
    <>
      <rect x="3.5" y="4.5" width="17" height="11" rx="2" />
      <path d="M9 19.5h6M12 15.5v4" />
      <path d="m7 10.5 2-2 2 3 2-4 2 3h2" />
    </>
  ),
  logout: (
    <>
      <path d="M14 4.5H6.5a2 2 0 0 0-2 2v11a2 2 0 0 0 2 2H14" />
      <path d="M10 12h10M16.5 8.5 20 12l-3.5 3.5" />
    </>
  ),
  chevrons: <path d="m8 9.5 4-4 4 4M8 14.5l4 4 4-4" />,
  chevron: <path d="m9 6 6 6-6 6" />,
  up: <path d="m6 15 6-6 6 6" />,
  down: <path d="m6 9 6 6 6-6" />,
  components: (
    <>
      <path d="m12 3.5 8.5 4.25L12 12 3.5 7.75 12 3.5Z" />
      <path d="m3.5 12 8.5 4.25L20.5 12" />
      <path d="m3.5 16.25 8.5 4.25 8.5-4.25" />
    </>
  ),
  language: (
    <>
      <circle cx="12" cy="12" r="8.5" />
      <path d="M3.5 12h17M12 3.5c2.3 2.4 3.4 5.2 3.4 8.5s-1.1 6.1-3.4 8.5c-2.3-2.4-3.4-5.2-3.4-8.5S9.7 5.9 12 3.5Z" />
    </>
  ),
  docs: (
    <>
      <path d="M5.5 4.5h9l4 4v11a1 1 0 0 1-1 1h-12a1 1 0 0 1-1-1v-14a1 1 0 0 1 1-1Z" />
      <path d="M14.5 4.5v4h4M8.5 12.5h7M8.5 16h5" />
    </>
  ),
};

/** Icons that point along the line of text: mirrored right to left, so they point the way the page reads. */
const DIRECTIONAL: ReadonlySet<IconName> = new Set<IconName>(['arrow', 'chevron', 'logout']);

export function Glyph({ name, className = 'size-5' }: { name: IconName; className?: string }) {
  return (
    <svg
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth={1.7}
      strokeLinecap="round"
      strokeLinejoin="round"
      aria-hidden="true"
      focusable="false"
      className={`shrink-0 ${DIRECTIONAL.has(name) ? 'rtl:-scale-x-100 ' : ''}${className}`}
    >
      {paths[name]}
    </svg>
  );
}
