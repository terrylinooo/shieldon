import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState, type ReactNode } from 'react';
import { Link } from 'react-router';
import { ApiError } from '../api/client';
import { useApi } from '../api/context';
import { keys, useSystem } from '../api/queries';
import type { HealthCheck, HealthStatus, McpStatus, SystemInfo, SystemPageLink, SystemRow } from '../api/types';
import { useCan } from '../auth';
import { mcpHint } from '../components/AgentConnect';
import { PageHeading } from '../components/Layout';
import { StorageCard } from '../components/StorageCard';
import {
  Badge,
  Button,
  Card,
  ErrorNotice,
  Loading,
  Notice,
  linkClass,
  rowClass,
  tableClass,
  tdClass,
  thClass,
  useErrorMessage,
  type Tone,
} from '../components/ui';
import { useI18n } from '../i18n';
import type { MessageKey } from '../i18n/en';

const HEALTH: HealthStatus[] = ['ok', 'warn', 'fail', 'skip'];

const HEALTH_TONE: Record<HealthStatus, Tone> = { ok: 'good', warn: 'warn', fail: 'bad', skip: 'neutral' };

/** Where each page a row links to lives, and what it takes to see it. */
const PAGES: Record<SystemPageLink, { to: string; label: MessageKey; permission: string }> = {
  settings: { to: '/settings', label: 'nav.settings', permission: 'settings:view' },
  components: { to: '/components', label: 'nav.components', permission: 'components:view' },
  edge: { to: '/edge', label: 'nav.edge', permission: 'edge:view' },
  users: { to: '/users', label: 'nav.users', permission: 'users:view' },
  api_keys: { to: '/api-keys', label: 'nav.apiKeys', permission: 'api_keys:view' },
};

/** Statuses that are fine, and those that need a hand. */
const GOOD = ['available', 'ready', 'shieldon'];
const WARN = ['not_installed', 'not_routed', 'incomplete'];

/** Facts rather than switches: shown as yes or no. */
const FACTS = ['config_cached', 'routes_cached', 'mcp_package', 'debug'];

/** Numbers with a unit, and what an empty one means. */
const UNITS: Record<string, { unit: MessageKey; empty?: MessageKey }> = {
  log_retention: { unit: 'system.days', empty: 'system.forever' },
  audit_retention: { unit: 'system.days', empty: 'system.forever' },
  session_minutes: { unit: 'system.minutes' },
  alert_throttle: { unit: 'system.seconds', empty: 'system.throttleOff' },
};

function statusTone(value: string): Tone {
  if (GOOD.includes(value)) {
    return 'good';
  }

  return WARN.includes(value) ? 'warn' : 'neutral';
}

/** A row's value, in words. */
function Value({ row }: { row: SystemRow }) {
  const { t, maybe } = useI18n();
  const { value } = row;

  if (row.kind === 'secret') {
    return <Badge tone={value === true ? 'good' : 'neutral'}>{t(value === true ? 'system.set' : 'system.notSet')}</Badge>;
  }

  if (row.kind === 'bool') {
    const fact = FACTS.includes(row.id);

    return (
      <Badge tone={value === true ? (row.id === 'debug' ? 'warn' : 'good') : 'neutral'}>
        {t(value === true ? (fact ? 'system.yes' : 'system.on') : fact ? 'system.no' : 'system.off')}
      </Badge>
    );
  }

  if (row.kind === 'status' && typeof value === 'string') {
    const label = maybe(`system.state.${row.id}.${value}`) ?? maybe(`system.state.${value}`) ?? value;

    return <Badge tone={value === 'gate' ? 'info' : statusTone(value)}>{label}</Badge>;
  }

  const units = UNITS[row.id];

  if (units !== undefined && (typeof value === 'number' || value === null)) {
    return <>{value === null ? (units.empty === undefined ? t('common.none') : t(units.empty)) : t(units.unit, { count: value })}</>;
  }

  if (row.id === 'two_factor' && value === '') {
    return <>{t('system.notRequired')}</>;
  }

  return value === null || value === '' ? <span className="text-muted">{t('common.none')}</span> : <span className="break-all font-mono text-xs">{String(value)}</span>;
}

/** What to do about a feature that is not there. */
function hint(row: SystemRow): MessageKey | null {
  if (row.id === 'mcp' && typeof row.value === 'string' && row.value !== 'available') {
    return mcpHint(row.value as Exclude<McpStatus, 'available'>);
  }

  return row.id === 'rest_api' && row.value === 'not_routed' ? 'system.hint.restNotRouted' : null;
}

/** Where a row's value comes from and how to change it. */
function Change({ row }: { row: SystemRow }) {
  const { t } = useI18n();
  const can = useCan();
  const page = row.page === null ? null : PAGES[row.page];
  const parts: ReactNode[] = [];

  if (row.env !== null) {
    parts.push(
      <span key="env">
        {t('system.envVar')} <code className="font-mono text-xs text-ink">{row.env}</code>
      </span>,
    );
  }

  if (row.config !== null) {
    parts.push(
      <span key="config">
        {t('system.configKey')} <code className="font-mono text-xs">{row.config}</code>
      </span>,
    );
  }

  if (page !== null) {
    parts.push(
      can(page.permission) ? (
        <Link key="page" to={page.to} className={linkClass}>
          {t('system.editOn', { page: t(page.label) })}
        </Link>
      ) : (
        <span key="page">{t('system.editOn', { page: t(page.label) })}</span>
      ),
    );
  }

  if (row.command !== null) {
    parts.push(
      <code key="command" className="font-mono text-xs text-ink">
        {row.command}
      </code>,
    );
  }

  return parts.length === 0 ? <span className="text-muted">{t('common.none')}</span> : <span className="grid gap-1 text-xs text-muted">{parts}</span>;
}

/** A table of rows: what, its value, and how to change it. */
function RowsTable({ caption, rows, variables = false }: { caption: string; rows: SystemRow[]; variables?: boolean }) {
  const { t, maybe } = useI18n();

  return (
    <div className="overflow-x-auto">
      <table className={tableClass}>
        <caption className="sr-only">{caption}</caption>
        <thead>
          <tr>
            <th scope="col" className={thClass}>
              {t(variables ? 'system.colVariable' : 'system.colSetting')}
            </th>
            <th scope="col" className={thClass}>
              {t('system.colValue')}
            </th>
            <th scope="col" className={thClass}>
              {t('system.colChange')}
            </th>
          </tr>
        </thead>
        <tbody>
          {rows.map((row) => {
            const help = hint(row);

            return (
              <tr key={row.id} className={rowClass}>
                <th scope="row" className={`${tdClass} font-medium ${variables ? 'font-mono text-xs' : ''}`}>
                  {variables ? row.id : (maybe(`system.row.${row.id}`) ?? row.id)}
                </th>
                <td className={tdClass}>
                  <span className="flex flex-wrap items-center gap-2">
                    <Value row={row} />
                    {row.stored && <Badge tone="info">{t('system.stored')}</Badge>}
                  </span>
                  {help !== null && <p className="mt-1.5 max-w-md text-xs text-muted">{t(help)}</p>}
                </td>
                <td className={tdClass}>
                  <Change row={{ ...row, env: variables ? null : row.env }} />
                </td>
              </tr>
            );
          })}
        </tbody>
      </table>
    </div>
  );
}

function HealthTable({ checks }: { checks: HealthCheck[] }) {
  const { t } = useI18n();

  return (
    <div className="overflow-x-auto">
      <table className={tableClass}>
        <caption className="sr-only">{t('system.health')}</caption>
        <thead>
          <tr>
            <th scope="col" className={thClass}>
              {t('system.colCheck')}
            </th>
            <th scope="col" className={thClass}>
              {t('system.colStatus')}
            </th>
            <th scope="col" className={thClass}>
              {t('system.colDetail')}
            </th>
          </tr>
        </thead>
        <tbody>
          {checks.map((check, index) => (
            <tr key={`${index}-${check.label}`} className={rowClass}>
              <th scope="row" className={`${tdClass} font-medium`}>
                {check.label === '' ? <span className="sr-only">{t('system.continued')}</span> : check.label}
              </th>
              <td className={tdClass}>
                <Badge tone={HEALTH_TONE[check.status]}>{t(`system.health.${check.status}`)}</Badge>
              </td>
              <td className={`${tdClass} break-words text-muted`}>{check.detail}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

function Health({ info }: { info: SystemInfo }) {
  const { t } = useI18n();
  const api = useApi();
  const queries = useQueryClient();
  const errorMessage = useErrorMessage();
  const canTest = useCan()('edge:test');
  const [message, setMessage] = useState<{ tone: 'success' | 'error'; text: string } | null>(null);

  const network = useMutation({
    mutationFn: () => api.systemNetworkChecks(),
    onSuccess: (result) => {
      queries.setQueryData(keys.system, result);
      setMessage({ tone: 'success', text: t('system.networkRan') });
    },
    onError: (error) => {
      setMessage({ tone: 'error', text: error instanceof ApiError && error.status === 429 ? t('system.networkThrottled') : errorMessage(error) });
    },
  });

  return (
    <Card
      flush
      title={t('system.health')}
      intro={t(info.health.network ? 'system.healthNetworkIntro' : 'system.healthIntro')}
      action={
        canTest ? (
          <Button
            disabled={network.isPending}
            onClick={() => {
              setMessage(null);
              network.mutate();
            }}
          >
            {t('system.runNetwork')}
          </Button>
        ) : undefined
      }
    >
      <div className="grid gap-3 px-5 pb-4 sm:px-6">
        <p className="flex flex-wrap gap-2" aria-label={t('system.summary')}>
          {HEALTH.map((status) => (
            <Badge key={status} tone={info.health.counts[status] > 0 ? HEALTH_TONE[status] : 'neutral'}>
              {t('system.count', { status: t(`system.health.${status}`), count: info.health.counts[status] })}
            </Badge>
          ))}
        </p>
        {canTest && <p className="text-xs text-muted">{t('system.networkIntro')}</p>}
        <div aria-live="polite" className="empty:hidden">
          {message !== null && <Notice tone={message.tone}>{message.text}</Notice>}
        </div>
      </div>
      <HealthTable checks={info.health.checks} />
    </Card>
  );
}

/**
 * How this install is set up and whether it is healthy: the versions,
 * the switches config/shieldon.php and .env hold, the environment
 * variables, and the doctor's checks. Read only.
 */
export function SystemPage() {
  const { t } = useI18n();
  const system = useSystem();
  const info = system.data;
  const cached = (id: string) => info?.install.find((row) => row.id === id)?.value === true;

  return (
    <>
      <PageHeading title={t('system.title')} intro={t('system.intro')} />
      {system.isPending && <Loading />}
      {system.isError && (
        <ErrorNotice
          error={system.error}
          onRetry={() => {
            void system.refetch();
          }}
        />
      )}
      {info !== undefined && (
        <div className="grid gap-5">
          {(cached('config_cached') || cached('routes_cached')) && (
            <div className="grid gap-2 rounded-xl border border-warn/25 bg-warn-soft px-4 py-3 text-sm text-ink">
              {cached('config_cached') && <p>{t('system.configCached')}</p>}
              {cached('routes_cached') && <p>{t('system.routesCached')}</p>}
            </div>
          )}
          <Card flush title={t('system.install')} intro={t('system.installIntro')}>
            <RowsTable caption={t('system.install')} rows={info.install} />
          </Card>
          <Card flush title={t('system.features')} intro={t('system.featuresIntro')}>
            <RowsTable caption={t('system.features')} rows={info.features} />
          </Card>
          <StorageCard storage={info.storage} />
          <Health info={info} />
          <Card
            flush
            title={t('system.variables')}
            intro={t('system.variablesIntro', { file: info.config_file ?? 'config/shieldon.php' })}
          >
            <RowsTable caption={t('system.variables')} rows={info.variables} variables />
          </Card>
        </div>
      )}
    </>
  );
}
