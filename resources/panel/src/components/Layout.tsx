import { useEffect, useRef, type ReactNode } from 'react';
import { NavLink, useLocation } from 'react-router';
import { useAuth } from '../auth';
import { useI18n } from '../i18n';
import type { MessageKey } from '../i18n/en';
import { AccountMenu } from './AccountMenu';
import { Glyph, type IconName } from './icons';
import { Logo } from './Logo';

/**
 * Each page of the menu, and the permission that shows it. "accounts":
 * only for the panel's own accounts, not the app's users in gate mode.
 * Account and API keys are in the account menu instead (AccountMenu),
 * the API docs at the top right.
 */
export const PAGES: { to: string; label: MessageKey; icon: IconName; permission: string; end?: boolean; accounts?: boolean }[] = [
  { to: '/', label: 'nav.dashboard', icon: 'dashboard', permission: 'dashboard:view', end: true },
  { to: '/rules', label: 'nav.rules', icon: 'rules', permission: 'rules:view' },
  { to: '/logs', label: 'nav.logs', icon: 'logs', permission: 'logs:view' },
  { to: '/edge', label: 'nav.edge', icon: 'edge', permission: 'edge:view' },
  { to: '/components', label: 'nav.components', icon: 'components', permission: 'components:view' },
  { to: '/settings', label: 'nav.settings', icon: 'settings', permission: 'settings:view' },
  { to: '/system', label: 'nav.system', icon: 'system', permission: 'system:view' },
  { to: '/users', label: 'nav.users', icon: 'users', permission: 'users:view' },
  { to: '/approvals', label: 'nav.approvals', icon: 'check', permission: 'approvals:view', accounts: true },
  { to: '/audit', label: 'nav.audit', icon: 'audit', permission: 'audit:view' },
];

/** The pages outside the menu, for the trail in the top bar. */
const OTHER_PAGES: { to: string; label: MessageKey; end?: boolean }[] = [
  { to: '/account', label: 'nav.account' },
  { to: '/api-keys', label: 'nav.apiKeys' },
  { to: '/api-docs', label: 'nav.apiDocs' },
];

export function Layout({ children }: { children: ReactNode }) {
  const { t } = useI18n();
  const { session, can } = useAuth();
  const location = useLocation();
  // Approvals are for the panel's own accounts, not the app's users in gate mode.
  const links = PAGES.filter((page) => (page.accounts !== true || session.user !== null) && can(page.permission));
  const main = useRef<HTMLElement>(null);
  const first = useRef(true);
  const current = [...links, ...OTHER_PAGES].find((link) =>
    link.end === true ? location.pathname === link.to : location.pathname.startsWith(link.to),
  );
  // The REST API and the MCP server take keys, which only the panel's own accounts have.
  const docs = session.user !== null && can('api_keys:view');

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
        className="sr-only focus:not-sr-only focus:fixed focus:start-3 focus:top-3 focus:z-20 focus:rounded-lg focus:bg-surface focus:px-4 focus:py-2 focus:shadow-card"
      >
        {t('app.skip')}
      </a>
      {/*
        The brand box sits above the menu, not in it, and is exactly as tall
        as the top bar (the same 3-pixel stripe, height and bottom border), so
        the two read as one header row. On wider screens the column is pinned
        to the window and only the menu below scrolls, so the logo stays put.
      */}
      <aside className="flex flex-col border-b border-line bg-surface md:sticky md:top-0 md:h-screen md:border-e md:border-b-0">
        <div className="shrink-0 border-b border-line">
          {/* bg-fixed: the stripe's gradient spans the window, so it runs on into the top bar's without a seam. */}
          <div aria-hidden="true" className="h-[3px] bg-brand bg-fixed" />
          <div className="flex h-16 items-center px-4 xl:px-5">
            <Logo />
          </div>
        </div>
        <nav aria-label={t('nav.label')} className="px-4 py-3 md:min-h-0 md:flex-1 md:overflow-y-auto md:py-6 xl:px-5">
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
        <div className="shrink-0 border-t border-line px-2 py-2 xl:px-3">
          <AccountMenu />
        </div>
      </aside>
      <div className="min-w-0">
        <header className="border-b border-line bg-surface md:sticky md:top-0 md:z-10">
          {/* On a small screen the brand box above already carries the stripe. */}
          <div aria-hidden="true" className="hidden h-[3px] bg-brand bg-fixed md:block" />
          <div className="mx-auto flex h-16 max-w-7xl items-center justify-between gap-3 px-4 sm:px-6 lg:px-10">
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
            {docs && (
              <NavLink
                to="/api-docs"
                className={({ isActive }) =>
                  `inline-flex shrink-0 items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-sm font-semibold transition-colors ${
                    isActive ? 'bg-accent-soft text-accent-ink' : 'text-muted hover:bg-hover hover:text-ink'
                  }`
                }
              >
                <Glyph name="docs" className="size-4" />
                {t('nav.apiDocs')}
              </NavLink>
            )}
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
