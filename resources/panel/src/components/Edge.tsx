import type { ReactNode } from 'react';
import { Link } from 'react-router';
import { useEdge } from '../api/queries';
import type { EdgeOverview, EdgeSync, RuleEdge } from '../api/types';
import { formatDateTime, formatNumber } from '../format';
import { useI18n } from '../i18n';
import { Badge, Card, Empty, linkClass, Loading, rowClass, tableClass, tdClass, thClass, useErrorMessage, type Tone } from './ui';

/** Each edge provider's name as people know it, by its driver key; the server sends the same once it has synced. */
export const PROVIDER_TITLES = {
  cloudflare: 'Cloudflare',
  aws: 'AWS WAF',
  google: 'Google Cloud Armor',
  azure: 'Azure WAF',
} as const;

/** A provider's title by its driver key, or the key itself for one this panel does not know. */
export function providerTitle(name: string): string {
  return Object.hasOwn(PROVIDER_TITLES, name) ? PROVIDER_TITLES[name as keyof typeof PROVIDER_TITLES] : name;
}

const STATE_TONE: Record<RuleEdge['state'], Tone> = {
  synced: 'good',
  partial: 'warn',
  pending: 'info',
  excluded: 'neutral',
};

/** Where a permanent ban stands at the edge, with each provider in its title. */
export function EdgeBadge({ edge }: { edge: RuleEdge }) {
  const { t } = useI18n();
  const label = t(`edge.state.${edge.state}`);
  const reason = edge.reason === null ? null : t(`edge.reason.${edge.reason}`);
  const providers = Object.entries(edge.providers)
    .map(([name, state]) => `${providerTitle(name)}: ${t(`edge.provider.${state}`)}`)
    .join(', ');
  const detail = [reason, providers].filter((part) => part !== null && part !== '').join(' · ');

  return (
    <span title={detail} className="inline-flex flex-col items-start gap-0.5">
      <Badge tone={STATE_TONE[edge.state]}>{label}</Badge>
      <span className="sr-only">{detail}</span>
    </span>
  );
}

function excludedCount(sync: EdgeSync): number {
  return Object.values(sync.excluded).reduce((sum, count) => sum + count, 0);
}

function SyncRow({ name, sync, problem, on }: { name: string; sync: EdgeSync | undefined; problem: string | undefined; on: boolean }) {
  const { t, tag } = useI18n();
  const failed = problem !== undefined || (sync !== undefined && !sync.succeeded);
  const message = problem ?? sync?.error ?? null;
  // Before the first sync there is no recorded title, so the panel's own stands in.
  const title = sync?.provider ?? providerTitle(name);

  return (
    <tr className={rowClass}>
      <th scope="row" className={`${tdClass} whitespace-nowrap font-medium`}>
        {title}
        {title !== name && <code className="ml-2 font-mono text-xs text-muted">{name}</code>}
      </th>
      <td className={`${tdClass} whitespace-nowrap text-muted`}>
        {sync === undefined ? t('edge.notYet') : formatDateTime(sync.synced_at, tag)}
      </td>
      <td className={tdClass}>
        {failed ? (
          <Badge tone="bad">{t('edge.failed')}</Badge>
        ) : sync === undefined ? (
          <Badge>{t('edge.notYet')}</Badge>
        ) : (
          <Badge tone="good">{t('edge.ok')}</Badge>
        )}
        {message !== null && <p className="mt-1.5 max-w-md text-xs text-bad">{message}</p>}
      </td>
      <td className={`${tdClass} tabular-nums`}>
        <span className="flex flex-col items-start gap-0.5">
          <span>{sync === undefined ? t('common.none') : sync.held === null ? t('edge.unknown') : formatNumber(sync.held, tag)}</span>
          {on && (
            <Link
              to={`/edge/blocklist/${name}`}
              className={`${linkClass} whitespace-nowrap text-xs`}
              aria-label={t('edge.viewAddressesOf', { provider: title })}
            >
              {t('edge.viewAddresses')}
            </Link>
          )}
        </span>
      </td>
      <td className={`${tdClass} text-muted tabular-nums`}>
        {sync === undefined ? (
          t('common.none')
        ) : (
          <span className="flex flex-col gap-0.5">
            <span>{t('edge.changes', { added: formatNumber(sync.added, tag), removed: formatNumber(sync.removed, tag) })}</span>
            {excludedCount(sync) > 0 && <span>{t('edge.excludedCount', { count: formatNumber(excludedCount(sync), tag) })}</span>}
            {sync.over_cap > 0 && <span className="text-warn">{t('edge.overCap', { count: formatNumber(sync.over_cap, tag) })}</span>}
          </span>
        )}
      </td>
    </tr>
  );
}

function Overview({ edge }: { edge: EdgeOverview }) {
  const { t, tag } = useI18n();
  const syncs = edge.syncs ?? [];
  // The configured drivers first, then any provider that was synced before.
  const names = [...new Set([...edge.drivers, ...syncs.map((sync) => sync.name)])];

  return (
    <>
      <div className="flex flex-wrap gap-2 px-5 pb-4 sm:px-6">
        {edge.dry_run && <Badge tone="warn">{t('edge.dryRun')}</Badge>}
        <Badge>{t('edge.cap', { count: formatNumber(edge.max_entries, tag) })}</Badge>
      </div>
      {edge.problems.edge !== undefined && <p className="px-5 pb-4 text-sm font-medium text-bad sm:px-6">{edge.problems.edge}</p>}
      {edge.syncs === null && <p className="px-5 pb-4 text-sm font-medium text-warn sm:px-6">{t('edge.unreadable')}</p>}
      <div className="overflow-x-auto">
        <table className={tableClass}>
          <caption className="sr-only">{t('edge.caption')}</caption>
          <thead>
            <tr>
              <th scope="col" className={thClass}>
                {t('edge.colProvider')}
              </th>
              <th scope="col" className={thClass}>
                {t('edge.colSynced')}
              </th>
              <th scope="col" className={thClass}>
                {t('edge.colResult')}
              </th>
              <th scope="col" className={thClass}>
                {t('edge.colHeld')}
              </th>
              <th scope="col" className={thClass}>
                {t('edge.colChanges')}
              </th>
            </tr>
          </thead>
          <tbody>
            {names.map((name) => (
              <SyncRow
                key={name}
                name={name}
                sync={syncs.find((sync) => sync.name === name)}
                problem={edge.problems[name]}
                on={edge.drivers.includes(name) && edge.problems[name] === undefined}
              />
            ))}
          </tbody>
        </table>
      </div>
    </>
  );
}

/** The edge firewalls on the dashboard: how they are set up and the last sync of each. */
export function EdgeCard({ className = '', title, action }: { className?: string; title?: string; action?: ReactNode }) {
  const { t } = useI18n();
  const message = useErrorMessage();
  const edge = useEdge();
  const data = edge.data;
  const configured = data !== undefined && (data.drivers.length > 0 || (data.syncs ?? []).length > 0);

  return (
    <Card title={title ?? t('edge.title')} intro={t('edge.intro')} action={action} className={className} flush>
      {edge.isPending && <Loading />}
      {edge.isError && (
        <p className="px-5 pb-5 text-sm font-medium text-bad sm:px-6">{t('edge.loadError', { message: message(edge.error) })}</p>
      )}
      {data !== undefined && !configured && <Empty>{t('edge.none')}</Empty>}
      {configured && <Overview edge={data} />}
    </Card>
  );
}
