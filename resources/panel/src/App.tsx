import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { lazy, Suspense, useState, type ReactElement } from 'react';
import { BrowserRouter, Navigate, Route, Routes, useLocation } from 'react-router';
import { ApiClient, ApiError } from './api/client';
import { ApiContext } from './api/context';
import { AuthProvider, useAuth } from './auth';
import { BrandProvider } from './brand';
import { ConfirmAccessProvider } from './components/ConfirmAccess';
import { Layout, PageHeading, PAGES } from './components/Layout';
import { Loading, Notice } from './components/ui';
import type { PanelConfig } from './config';
import { I18nProvider, useI18n } from './i18n';
import { AccountPage, RequiredSetupPage } from './pages/AccountPage';
import { ApiKeysPage } from './pages/ApiKeysPage';
import { ApprovalsPage } from './pages/ApprovalsPage';
import { AuditPage } from './pages/AuditPage';
import { ComponentsPage } from './pages/ComponentsPage';
import { DashboardPage } from './pages/DashboardPage';
import { EdgeBlocklistPage } from './pages/EdgeBlocklistPage';
import { EdgePage } from './pages/EdgePage';
import { EdgeRangesPage } from './pages/EdgeRangesPage';
import { LoginPage } from './pages/LoginPage';
import { LogsPage } from './pages/LogsPage';
import { RulesPage } from './pages/RulesPage';
import { SettingsPage } from './pages/SettingsPage';
import { SystemPage } from './pages/SystemPage';
import { UsersPage } from './pages/UsersPage';

// The API docs are read now and then, and carry their own viewer: a chunk of their own.
const ApiDocsPage = lazy(() => import('./pages/ApiDocsPage').then((module) => ({ default: module.ApiDocsPage })));

/**
 * The API docs' heading comes with the panel, so it is there to take the
 * focus after navigation (Layout) while the rest loads.
 */
function ApiDocs() {
  const { t } = useI18n();

  return (
    <>
      <PageHeading title={t('apiDocs.title')} intro={t('apiDocs.intro')} />
      <Suspense fallback={<Loading />}>
        <ApiDocsPage />
      </Suspense>
    </>
  );
}

export function createQueryClient(): QueryClient {
  return new QueryClient({
    defaultOptions: {
      queries: {
        // A refusal (401, 403, 419, 422) will not change by asking again.
        retry: (failures, error) => failures < 1 && !(error instanceof ApiError && error.status < 500),
        refetchOnWindowFocus: false,
        staleTime: 10_000,
      },
    },
  });
}

/**
 * A page that needs a permission to be seen; the API refuses its data
 * anyway, this only says so plainly.
 */
function Allowed({ permission, children }: { permission: string; children: ReactElement }) {
  const { t } = useI18n();
  const { can } = useAuth();

  return can(permission) ? children : <Notice tone="error">{t('errors.pageForbidden')}</Notice>;
}

/** The first page the person may see, for "/" when the dashboard is not one. */
function Home() {
  const { can } = useAuth();
  const first = PAGES.find((page) => page.accounts !== true && can(page.permission));

  return can('dashboard:view') || first === undefined ? (
    <Allowed permission="dashboard:view">
      <DashboardPage />
    </Allowed>
  ) : (
    <Navigate to={first.to} replace />
  );
}

export function Pages() {
  return (
    <Layout>
      <Routes>
        <Route index element={<Home />} />
        <Route path="rules" element={<Allowed permission="rules:view"><RulesPage /></Allowed>} />
        <Route path="logs" element={<Allowed permission="logs:view"><LogsPage /></Allowed>} />
        <Route path="edge/:tab?" element={<Allowed permission="edge:view"><EdgePage /></Allowed>} />
        <Route path="edge/blocklist/:provider" element={<Allowed permission="edge:view"><EdgeBlocklistPage /></Allowed>} />
        <Route path="edge/ranges/:edge" element={<Allowed permission="edge:view"><EdgeRangesPage /></Allowed>} />
        <Route path="components/:tab?" element={<Allowed permission="components:view"><ComponentsPage /></Allowed>} />
        <Route path="settings" element={<Allowed permission="settings:view"><SettingsPage /></Allowed>} />
        <Route path="system" element={<Allowed permission="system:view"><SystemPage /></Allowed>} />
        <Route path="users" element={<Allowed permission="users:view"><UsersPage /></Allowed>} />
        <Route path="api-keys" element={<Allowed permission="api_keys:view"><ApiKeysPage /></Allowed>} />
        <Route
          path="api-docs/:tab?"
          element={
            <Allowed permission="api_keys:view">
              <ApiDocs />
            </Allowed>
          }
        />
        <Route path="approvals" element={<Allowed permission="approvals:view"><ApprovalsPage /></Allowed>} />
        <Route path="audit" element={<Allowed permission="audit:view"><AuditPage /></Allowed>} />
        <Route path="account" element={<AccountPage />} />
        <Route path="*" element={<Navigate to="/" replace />} />
      </Routes>
    </Layout>
  );
}

/**
 * Who sees what: the login page for a guest (Shieldon's accounts), the
 * second factor's setup when an Owner requires it, the panel otherwise.
 */
function Screens() {
  const { t } = useI18n();
  const { session } = useAuth();
  const { pathname } = useLocation();
  const signedIn = session.state === 'signed_in' || session.state === 'two_factor_setup';

  if (pathname === '/login') {
    return signedIn || session.mode === 'gate' ? <Navigate to="/" replace /> : <LoginPage />;
  }

  if (session.state === 'two_factor_setup') {
    return <RequiredSetupPage />;
  }

  if (!signedIn) {
    return session.mode === 'gate' ? (
      <div className="mx-auto max-w-xl p-6">
        <Notice tone="error">{t('errors.noAccess')}</Notice>
      </div>
    ) : (
      <Navigate to="/login" replace />
    );
  }

  return <Pages />;
}

export function App({ config, client }: { config: PanelConfig; client?: ApiClient }) {
  const [api] = useState(() => client ?? new ApiClient(config.apiPath, config.csrfToken));
  const [queries] = useState(createQueryClient);

  return (
    <I18nProvider locale={config.locale}>
      <ApiContext.Provider value={api}>
        <QueryClientProvider client={queries}>
          <BrandProvider appName={config.appName} logo={config.logo}>
            <BrowserRouter basename={config.basePath}>
              <AuthProvider>
                <ConfirmAccessProvider>
                  <Screens />
                </ConfirmAccessProvider>
              </AuthProvider>
            </BrowserRouter>
          </BrandProvider>
        </QueryClientProvider>
      </ApiContext.Provider>
    </I18nProvider>
  );
}
