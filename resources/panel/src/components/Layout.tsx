import { useEffect, useRef, type ReactNode } from 'react';
import { NavLink, useLocation } from 'react-router';
import { useI18n } from '../i18n';
import type { MessageKey } from '../i18n/en';
import { useTheme, type Theme } from '../theme';
import { Glyph, type IconName } from './icons';
import { Logo } from './Logo';

const links: { to: string; label: MessageKey; icon: IconName; end?: boolean }[] = [
  { to: '/', label: 'nav.dashboard', icon: 'dashboard', end: true },
  { to: '/rules', label: 'nav.rules', icon: 'rules' },
  { to: '/logs', label: 'nav.logs', icon: 'logs' },
  { to: '/settings', label: 'nav.settings', icon: 'settings' },
];

function ThemePicker() {
  const { t } = useI18n();
  const [theme, setTheme] = useTheme();

  return (
    <label className="flex items-center gap-2 rounded-lg border border-line bg-surface px-2.5 text-sm text-muted">
      <Glyph name="theme" className="size-4" />
      <span className="sr-only">{t('theme.label')}</span>
      <select
        className="min-h-9 cursor-pointer bg-transparent pr-7 text-sm font-medium text-ink focus:outline-none"
        value={theme}
        onChange={(event) => {
          setTheme(event.target.value as Theme);
        }}
      >
        <option value="system">{t('theme.system')}</option>
        <option value="light">{t('theme.light')}</option>
        <option value="dark">{t('theme.dark')}</option>
      </select>
    </label>
  );
}

export function Layout({ children }: { children: ReactNode }) {
  const { t } = useI18n();
  const location = useLocation();
  const main = useRef<HTMLElement>(null);
  const first = useRef(true);
  const current = links.find((link) =>
    link.end === true ? location.pathname === link.to : location.pathname.startsWith(link.to),
  );

  // After moving to another page, put focus on its heading so screen
  // readers announce it, as a full page load would.
  useEffect(() => {
    if (first.current) {
      first.current = false;
      return;
    }

    main.current?.querySelector<HTMLElement>('h1')?.focus();
  }, [location.pathname]);

  return (
    <div className="min-h-screen bg-canvas text-ink md:grid md:grid-cols-[13rem_minmax(0,1fr)] xl:grid-cols-[15rem_minmax(0,1fr)]">
      <a
        href="#shieldon-main"
        className="sr-only focus:not-sr-only focus:fixed focus:left-3 focus:top-3 focus:z-20 focus:rounded-lg focus:bg-surface focus:px-4 focus:py-2 focus:shadow-card"
      >
        {t('app.skip')}
      </a>
      <aside className="flex flex-col gap-4 border-b border-line bg-surface px-4 py-3 md:sticky md:top-0 md:h-screen md:gap-10 md:border-r md:border-b-0 md:px-4 md:py-7 xl:px-5">
        <Logo />
        <nav aria-label={t('nav.label')}>
          <ul className="flex flex-wrap gap-1 md:flex-col md:gap-1.5">
            {links.map((link) => (
              <li key={link.to}>
                <NavLink
                  to={link.to}
                  end={link.end ?? false}
                  className={({ isActive }) =>
                    `flex items-center gap-3 rounded-xl px-3 py-2 text-sm font-semibold transition-colors md:py-2.5 ${
                      isActive ? 'bg-accent-soft text-accent-ink' : 'text-muted hover:bg-hover hover:text-ink'
                    }`
                  }
                >
                  <Glyph name={link.icon} />
                  {t(link.label)}
                </NavLink>
              </li>
            ))}
          </ul>
        </nav>
      </aside>
      <div className="min-w-0">
        <header className="border-b border-line bg-surface">
          <div aria-hidden="true" className="h-[3px] bg-brand" />
          <div className="mx-auto flex h-14 max-w-7xl items-center justify-between gap-3 px-4 sm:px-6 lg:px-10">
            <p className="flex min-w-0 items-center gap-2 text-sm">
              <span className="text-muted">{t('app.title')}</span>
              {current !== undefined && (
                <>
                  <span aria-hidden="true" className="text-muted">
                    /
                  </span>
                  <span className="truncate font-semibold text-ink">{t(current.label)}</span>
                </>
              )}
            </p>
            <ThemePicker />
          </div>
        </header>
        <main id="shieldon-main" ref={main} tabIndex={-1} className="mx-auto max-w-7xl px-4 py-8 focus:outline-none sm:px-6 lg:px-10">
          {children}
        </main>
      </div>
    </div>
  );
}

/**
 * The page's heading and the document title. The heading takes focus
 * after navigation (see Layout).
 */
export function PageHeading({ title, intro, aside }: { title: string; intro?: string; aside?: ReactNode }) {
  const { t } = useI18n();

  useEffect(() => {
    document.title = `${title} · ${t('app.title')}`;
  }, [title, t]);

  return (
    <div className="mb-7 flex flex-wrap items-end justify-between gap-4">
      <div className="min-w-0">
        <h1 tabIndex={-1} className="text-3xl font-bold tracking-tight text-ink focus:outline-none sm:text-4xl">
          {title}
        </h1>
        {intro !== undefined && <p className="mt-2 max-w-3xl text-sm text-muted sm:text-base">{intro}</p>}
      </div>
      {aside}
    </div>
  );
}
