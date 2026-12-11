import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { useState } from 'react';
import { BrowserRouter, Navigate, Route, Routes } from 'react-router';
import { ApiClient, ApiError } from './api/client';
import { ApiContext } from './api/context';
import { BrandProvider } from './brand';
import { Layout } from './components/Layout';
import type { PanelConfig } from './config';
import { I18nProvider } from './i18n';
import { DashboardPage } from './pages/DashboardPage';
import { EdgeBlocklistPage } from './pages/EdgeBlocklistPage';
import { EdgePage } from './pages/EdgePage';
import { EdgeRangesPage } from './pages/EdgeRangesPage';
import { LogsPage } from './pages/LogsPage';
import { RulesPage } from './pages/RulesPage';
import { SettingsPage } from './pages/SettingsPage';

export function createQueryClient(): QueryClient {
  return new QueryClient({
    defaultOptions: {
      queries: {
        // A refusal (403, 419, 422) will not change by asking again.
        retry: (failures, error) => failures < 1 && !(error instanceof ApiError && error.status < 500),
        refetchOnWindowFocus: false,
        staleTime: 10_000,
      },
    },
  });
}

export function Pages() {
  return (
    <Layout>
      <Routes>
        <Route index element={<DashboardPage />} />
        <Route path="rules" element={<RulesPage />} />
        <Route path="logs" element={<LogsPage />} />
        <Route path="edge" element={<EdgePage />} />
        <Route path="edge/blocklist/:provider" element={<EdgeBlocklistPage />} />
        <Route path="edge/ranges/:edge" element={<EdgeRangesPage />} />
        <Route path="settings" element={<SettingsPage />} />
        <Route path="*" element={<Navigate to="/" replace />} />
      </Routes>
    </Layout>
  );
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
              <Pages />
            </BrowserRouter>
          </BrandProvider>
        </QueryClientProvider>
      </ApiContext.Provider>
    </I18nProvider>
  );
}
