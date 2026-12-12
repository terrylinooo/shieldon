import { Navigate, NavLink, useParams } from 'react-router';
import { useApi } from '../api/context';
import { useApiDocs, useOpenApi } from '../api/queries';
import { useAuth } from '../auth';
import { McpReference } from '../components/McpReference';
import { OpenApiView } from '../components/OpenApiView';
import { ErrorNotice, Loading, Notice } from '../components/ui';
import { useI18n } from '../i18n';

const tabClass = ({ isActive }: { isActive: boolean }) =>
  `-mb-px border-b-2 px-4 py-2.5 text-sm font-semibold transition-colors ${
    isActive ? 'border-accent text-accent-ink' : 'border-transparent text-muted hover:border-line hover:text-ink'
  }`;

function RestTab() {
  const api = useApi();
  const docs = useApiDocs();
  const document = useOpenApi();

  if (docs.isError || document.isError) {
    return (
      <ErrorNotice
        error={docs.error ?? document.error}
        onRetry={() => {
          void docs.refetch();
          void document.refetch();
        }}
      />
    );
  }

  if (docs.data === undefined || document.data === undefined) {
    return <Loading />;
  }

  return <OpenApiView doc={document.data} api={docs.data.api} downloadUrl={api.url('/docs/openapi.json')} />;
}

function McpTab() {
  const docs = useApiDocs();

  if (docs.isError) {
    return (
      <ErrorNotice
        error={docs.error}
        onRetry={() => {
          void docs.refetch();
        }}
      />
    );
  }

  return docs.data === undefined ? <Loading /> : <McpReference mcp={docs.data.mcp} />;
}

/**
 * The docs of what this install serves to scripts and agents: the REST
 * API, from the OpenAPI document it serves, and the MCP server, from its
 * own tool definitions. A chunk of its own, below the heading (App.tsx).
 */
export function ApiDocsPage() {
  const { t } = useI18n();
  const { session } = useAuth();
  const { tab } = useParams();

  if (tab !== undefined && tab !== 'mcp') {
    return <Navigate to="/api-docs" replace />;
  }

  return session.user === null ? (
    <Notice tone="error">{t('apiDocs.gate')}</Notice>
  ) : (
    <>
      <nav aria-label={t('apiDocs.tabs')} className="mb-6 flex gap-1 border-b border-line">
        <NavLink to="/api-docs" end className={tabClass}>
          {t('apiDocs.tab.rest')}
        </NavLink>
        <NavLink to="/api-docs/mcp" className={tabClass}>
          {t('apiDocs.tab.mcp')}
        </NavLink>
      </nav>
      {tab === 'mcp' ? <McpTab /> : <RestTab />}
    </>
  );
}
