import { Link } from 'react-router';
import { useEdgeRanges } from '../api/queries';
import type { EdgeRangesSummary } from '../api/types';
import { formatNumber } from '../format';
import { useI18n } from '../i18n';
import { Badge, Card, linkClass, Loading, rowClass, tableClass, tdClass, thClass, useErrorMessage } from './ui';

/** Where an edge's ranges come from, in words. */
export function RangesSource({ edge }: { edge: EdgeRangesSummary }) {
  const { t } = useI18n();

  if (edge.edited !== null) {
    return <>{t('ranges.edited', { date: edge.edited })}</>;
  }

  return <>{t(edge.refreshed ? 'ranges.refreshed' : 'ranges.shipped', { date: edge.updated })}</>;
}

/** The edge networks' published ranges, as the trusted-proxy presets read them. */
export function EdgeRangesCard({ className = '' }: { className?: string }) {
  const { t, tag } = useI18n();
  const message = useErrorMessage();
  const ranges = useEdgeRanges();

  return (
    <Card flush title={t('ranges.card')} intro={t('ranges.cardIntro')} className={className}>
      {ranges.isPending && (
        <div className="px-5 pb-5 sm:px-6">
          <Loading />
        </div>
      )}
      {ranges.isError && <p className="px-5 pb-5 text-sm font-medium text-bad sm:px-6">{t('ranges.loadError', { message: message(ranges.error) })}</p>}
      {ranges.data !== undefined && (
        <div className="overflow-x-auto">
          <table className={tableClass}>
            <caption className="sr-only">{t('ranges.card')}</caption>
            <thead>
              <tr>
                <th scope="col" className={thClass}>
                  {t('ranges.colEdge')}
                </th>
                <th scope="col" className={thClass}>
                  {t('ranges.colSource')}
                </th>
                <th scope="col" className={thClass}>
                  IPv4
                </th>
                <th scope="col" className={thClass}>
                  IPv6
                </th>
                <th scope="col" className={thClass}>
                  {t('rules.colActions')}
                </th>
              </tr>
            </thead>
            <tbody>
              {ranges.data.edges.map((edge) => (
                <tr key={edge.edge} className={rowClass}>
                  <th scope="row" className={`${tdClass} whitespace-nowrap font-medium`}>
                    <span className="flex flex-wrap items-center gap-2">
                      {edge.label}
                      {edge.active && <Badge tone="good">{t('ranges.active')}</Badge>}
                    </span>
                  </th>
                  <td className={`${tdClass} text-muted`}>
                    <RangesSource edge={edge} />
                    {edge.problem !== null && <p className="mt-1 max-w-md text-xs font-medium text-bad">{edge.problem}</p>}
                  </td>
                  <td className={`${tdClass} tabular-nums`}>{formatNumber(edge.ipv4, tag)}</td>
                  <td className={`${tdClass} tabular-nums`}>{formatNumber(edge.ipv6, tag)}</td>
                  <td className={tdClass}>
                    <Link to={`/edge/ranges/${edge.edge}`} className={linkClass} aria-label={t('ranges.openLabel', { edge: edge.label })}>
                      {t('ranges.open')}
                    </Link>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </Card>
  );
}
