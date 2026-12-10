import { useEffect, useRef, type ReactNode } from 'react';
import { NavLink, useLocation } from 'react-router';
import { useI18n } from '../i18n';
import type { MessageKey } from '../i18n/en';
import { useTheme, type Theme } from '../theme';
import { inputClass } from './ui';

const links: { to: string; label: MessageKey; end?: boolean }[] = [
  { to: '/', label: 'nav.dashboard', end: true },
  { to: '/rules', label: 'nav.rules' },
  { to: '/logs', label: 'nav.logs' },
  { to: '/settings', label: 'nav.settings' },
];

export function Layout({ children }: { children: ReactNode }) {
  const { t } = useI18n();
  const [theme, setTheme] = useTheme();
  const location = useLocation();
  const main = useRef<HTMLElement>(null);
  const first = useRef(true);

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
    <div className="min-h-screen bg-slate-100 text-slate-900 dark:bg-slate-950 dark:text-slate-100">
      <a
        href="#shieldon-main"
        className="sr-only focus:not-sr-only focus:absolute focus:left-2 focus:top-2 focus:z-10 focus:rounded focus:bg-white focus:px-3 focus:py-2 focus:text-slate-900"
      >
        {t('app.skip')}
      </a>
      <header className="border-b border-slate-300 bg-white dark:border-slate-700 dark:bg-slate-900">
        <div className="mx-auto flex max-w-6xl flex-wrap items-center gap-4 px-4 py-3">
          <span className="text-lg font-bold">{t('app.title')}</span>
          <nav aria-label={t('nav.label')} className="flex-1">
            <ul className="flex flex-wrap gap-1">
              {links.map((link) => (
                <li key={link.to}>
                  <NavLink
                    to={link.to}
                    end={link.end ?? false}
                    className={({ isActive }) =>
                      `block rounded-md px-3 py-1.5 text-sm font-medium ${
                        isActive
                          ? 'bg-blue-700 text-white dark:bg-blue-300 dark:text-slate-950'
                          : 'hover:bg-slate-200 dark:hover:bg-slate-800'
                      }`
                    }
                  >
                    {t(link.label)}
                  </NavLink>
                </li>
              ))}
            </ul>
          </nav>
          <label className="flex items-center gap-2 text-sm">
            <span>{t('theme.label')}</span>
            <select
              className={`${inputClass} w-auto`}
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
        </div>
      </header>
      <main id="shieldon-main" ref={main} tabIndex={-1} className="mx-auto max-w-6xl px-4 py-6 focus:outline-none">
        {children}
      </main>
    </div>
  );
}

/**
 * The page's heading and the document title. The heading takes focus
 * after navigation (see Layout).
 */
export function PageHeading({ title, intro }: { title: string; intro?: string }) {
  const { t } = useI18n();

  useEffect(() => {
    document.title = `${title} · ${t('app.title')}`;
  }, [title, t]);

  return (
    <div className="mb-6">
      <h1 tabIndex={-1} className="text-2xl font-bold focus:outline-none">
        {title}
      </h1>
      {intro !== undefined && <p className="mt-1 max-w-3xl text-sm text-slate-700 dark:text-slate-300">{intro}</p>}
    </div>
  );
}
