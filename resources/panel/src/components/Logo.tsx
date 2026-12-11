import { Link } from 'react-router';
import shieldonLogo from '../assets/shieldon-logo.png';
import { useBrand } from '../brand';
import { useI18n } from '../i18n';

/**
 * The official Shieldon logo, shield and wordmark, shown when no custom
 * logo is set. Vite bundles it into the built assets, so it is served from
 * the panel's own address like the script, and a Content-Security-Policy
 * with img-src 'self' allows it. At 162 pixels high it stays sharp in the
 * 40-pixel box on screens of up to 4x.
 */
export const SHIELDON_LOGO: string = shieldonLogo;

/**
 * A logo image in a box of fixed height, so a logo of any shape fits: it
 * is scaled to the box's height, never stretched. The height is set, not
 * just capped, because an SVG with only a viewBox has no size of its own
 * and would otherwise shrink to nothing; its width follows its shape. Only ever an <img>, never
 * the file's markup, so an SVG logo cannot run script in the panel.
 */
export function LogoImage({ src, alt, className = '' }: { src: string; alt: string; className?: string }) {
  return (
    <span className={`flex h-10 min-w-0 items-center ${className}`}>
      <img src={src} alt={alt} className="block h-10 w-auto max-w-full object-contain object-left" />
    </span>
  );
}

/**
 * The logo at the top left of every page, linking to the dashboard: the
 * one uploaded on the Settings screen or set in config/shieldon.php,
 * named after the app, or else the Shieldon logo. Both go in the same
 * box, so they line up the same way. Everything that decides how the logo
 * looks is here, so it is the one place to change it.
 */
export function Logo() {
  const { t } = useI18n();
  const { appName, logo } = useBrand();

  return (
    <Link to="/" className="flex min-w-0 items-center rounded-xl px-1 py-1">
      <LogoImage
        src={logo.url ?? SHIELDON_LOGO}
        alt={logo.url === null ? t('app.title') : appName}
        className="max-w-full"
      />
    </Link>
  );
}
