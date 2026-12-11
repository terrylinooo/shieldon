import { useId } from 'react';
import { Link } from 'react-router';
import { useBrand } from '../brand';
import { useI18n } from '../i18n';

/**
 * The Shieldon mark: a shield, half filled, on a teal-to-blue tile. Its
 * colours are fixed on purpose rather than read from the theme, so the
 * brand mark looks the same in the light and dark themes.
 */
export function ShieldonMark() {
  const gradient = `${useId().replace(/\W/g, '')}-mark`;

  return (
    <svg viewBox="0 0 40 40" aria-hidden="true" focusable="false" className="size-10 shrink-0 drop-shadow-sm">
      <defs>
        <linearGradient id={gradient} x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" stopColor="#08796d" />
          <stop offset="1" stopColor="#175eaa" />
        </linearGradient>
      </defs>
      <rect width="40" height="40" rx="11" fill={`url(#${gradient})`} />
      <path
        d="M20 8.5 29 12v7.2c0 6.2-4.2 10.4-9 12.6-4.8-2.2-9-6.4-9-12.6V12Z"
        fill="none"
        stroke="#fff"
        strokeWidth="2"
        strokeLinejoin="round"
      />
      <path d="M20 8.5 11 12v7.2c0 6.2 4.2 10.4 9 12.6Z" fill="#fff" />
    </svg>
  );
}

/**
 * A logo image in a box of fixed height, so a logo of any shape fits: it
 * is scaled to the box's height, never stretched. The height is set, not
 * just capped, because an SVG with only a viewBox has no size of its own
 * and would otherwise shrink to nothing; its width follows its shape. Only ever an <img>, never
 * the file's markup, so an SVG logo cannot run script in the panel. Only
 * one logo can be set and most are dark on a transparent background, so
 * the dark theme puts it on a light plate rather than letting it vanish.
 */
export function LogoImage({ src, alt, className = '' }: { src: string; alt: string; className?: string }) {
  return (
    <span className={`flex h-10 min-w-0 items-center dark:rounded-lg dark:bg-white/90 dark:px-2 ${className}`}>
      <img src={src} alt={alt} className="block h-10 w-auto max-w-full object-contain object-left" />
    </span>
  );
}

/**
 * The logo at the top left of every page, linking to the dashboard: the
 * one uploaded on the Settings screen or set in config/shieldon.php,
 * named after the app, or else the Shieldon mark and name. Everything
 * that decides how the logo looks is here, so it is the one place to
 * change it.
 */
export function Logo() {
  const { t } = useI18n();
  const { appName, logo } = useBrand();

  return (
    <Link to="/" className="flex min-w-0 items-center gap-3 rounded-xl px-1 py-1">
      {logo.url === null ? (
        <>
          <ShieldonMark />
          <span className="truncate text-xl font-bold tracking-tight text-ink">{t('app.title')}</span>
        </>
      ) : (
        <LogoImage src={logo.url} alt={appName} className="max-w-full" />
      )}
    </Link>
  );
}
