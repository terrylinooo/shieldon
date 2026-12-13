import { useId, type ReactNode } from 'react';
import { Link } from 'react-router';
import { useDashboard } from '../api/queries';
import type { Dashboard, LogAction } from '../api/types';
import { useCan } from '../auth';
import { EdgeCard } from '../components/Edge';
import { Glyph, type IconName } from '../components/icons';
import { PageHeading } from '../components/Layout';
import { Badge, Card, cardClass, Empty, ErrorNotice, Loading, toneClass, type Tone } from '../components/ui';
import { formatDate, formatDateTime, formatNumber, formatSeconds } from '../format';
import { useI18n } from '../i18n';
import type { MessageKey } from '../i18n/en';

const ACTIONS: { action: Exclude<LogAction, 'allow'>; icon: IconName; tone: Tone }[] = [
  { action: 'deny', icon: 'deny', tone: 'bad' },
  { action: 'challenge', icon: 'challenge', tone: 'warn' },
  { action: 'queue', icon: 'queue', tone: 'info' },
];
const RULE_TYPES = [
  { type: 'allow', tone: 'good' },
  { type: 'deny', tone: 'bad' },
  { type: 'temporary_deny', tone: 'warn' },
] as const;

const BUILTIN_STAGE_KEYS: Readonly<Record<string, MessageKey>> = {
  IpRule: 'stage.ip.name',
  RuleListRule: 'stage.rule_list.name',
  TrustedBotRule: 'stage.trusted_bots.name',
  HoneypotRule: 'stage.honeypot.name',
  ProbeRule: 'stage.probes.name',
  UserAgentRule: 'stage.user_agent.name',
  HeaderRule: 'stage.header.name',
  RdnsRule: 'stage.rdns.name',
  FrequencyFilter: 'stage.frequency.name',
  CookieFilter: 'stage.cookie.name',
  RefererFilter: 'stage.referer.name',
  MultiSessionFilter: 'stage.multi_session.name',
  SessionLimitFilter: 'stage.session_limit.name',
};

/** One kind of blocked request: its count for the period and the last day. */
function Kpi({ stats, entry }: { stats: Dashboard['stats']; entry: (typeof ACTIONS)[number] }) {
  const { t, tag } = useI18n();

  return (
    <section className={`${cardClass} p-5`}>
      <div className="flex items-center gap-3">
        <span className={`grid size-9 place-items-center rounded-xl ${toneClass[entry.tone]}`}>
          <Glyph name={entry.icon} />
        </span>
        <h2 className="text-base font-semibold text-ink">{t(`action.${entry.action}`)}</h2>
      </div>
      <dl className="mt-4 flex flex-col items-start text-xs text-muted">
        <dt className="order-2 mt-0.5">{t('dashboard.period', { days: stats.days })}</dt>
        <dd className="order-1 text-3xl font-bold tracking-tight text-ink tabular-nums">
          {formatNumber(stats.period[entry.action], tag)}
        </dd>
        <dt className="sr-only order-3">{t('dashboard.lastDay')}</dt>
        <dd className="order-4 mt-3 font-medium lg:rounded-full lg:bg-subtle lg:px-2.5 lg:py-1 lg:ring-1 lg:ring-line lg:ring-inset">
          {t('dashboard.inLastDay', { count: formatNumber(stats.last_day[entry.action], tag) })}
        </dd>
      </dl>
    </section>
  );
}

const DAY = 86_400_000;

/**
 * A round, even number at or above $value for the top of the chart, so
 * the middle line is a whole number of requests too.
 */
function ceiling(value: number): number {
  const unit = 10 ** Math.floor(Math.log10(value)) / 2;

  return Math.max(2, Math.ceil(Math.ceil(value / unit) * unit / 2) * 2);
}

interface Point {
  since: string;
  x: number;
  y: number;
}

/** A smooth line through the points, in a 100 × 100 box. */
function curve(points: Point[]): string {
  return points
    .map(({ x, y }, index) => {
      const previous = points[index - 1];

      if (previous === undefined) {
        return `M${String(x)} ${String(y)}`;
      }

      const mid = (previous.x + x) / 2;

      return `C${String(mid)} ${String(previous.y)} ${String(mid)} ${String(y)} ${String(x)} ${String(y)}`;
    })
    .join(' ');
}

function Daily({ daily }: { daily: Dashboard['stats']['daily'] }) {
  const { tag } = useI18n();
  const gradient = `${useId().replace(/\W/g, '')}-fill`;
  const stroke = `${gradient}-line`;
  const top = ceiling(Math.max(...daily.map((day) => day.count)));
  const points = daily.map(
    (day, index): Point => ({ since: day.since, x: ((index + 0.5) / daily.length) * 100, y: 100 - (day.count / top) * 100 }),
  );
  const line = curve(points);
  const first = points[0] as Point;
  const last = points.at(-1) as Point;

  return (
    <div className="grid grid-cols-[auto_minmax(0,1fr)] gap-x-3">
      <div aria-hidden="true" className="flex h-44 flex-col justify-between text-end text-xs text-muted tabular-nums">
        <span className="-translate-y-1/2">{formatNumber(top, tag)}</span>
        <span>{formatNumber(top / 2, tag)}</span>
        <span className="translate-y-1/2">0</span>
      </div>
      <div className="relative h-44">
        <div aria-hidden="true" className="absolute inset-0 flex flex-col justify-between">
          <span className="border-t border-line" />
          <span className="border-t border-dashed border-line" />
          <span className="border-t border-line" />
        </div>
        {/* Time runs the way the page reads: right to left in Arabic, as the days below do. */}
        <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true" className="absolute inset-0 size-full overflow-visible rtl:-scale-x-100">
          <defs>
            <linearGradient id={gradient} x1="0" y1="0" x2="0" y2="1">
              <stop offset="0" className="[stop-color:var(--sh-chart-fill)] [stop-opacity:0.28]" />
              <stop offset="1" className="[stop-color:var(--sh-chart-fill)] [stop-opacity:0.02]" />
            </linearGradient>
            <linearGradient id={stroke} x1="0" y1="0" x2="1" y2="0">
              <stop offset="0" className="[stop-color:var(--sh-chart-line-from)]" />
              <stop offset="1" className="[stop-color:var(--sh-chart-line-to)]" />
            </linearGradient>
          </defs>
          <path d={`${line} L${String(last.x)} 100 L${String(first.x)} 100 Z`} fill={`url(#${gradient})`} />
          <path d={line} fill="none" stroke={`url(#${stroke})`} strokeWidth="3" vectorEffect="non-scaling-stroke" />
        </svg>
        {points.map(({ since, x, y }) => (
          <span
            key={since}
            aria-hidden="true"
            className="absolute size-2.5 -translate-x-1/2 translate-y-1/2 rounded-full border-2 border-chart-from bg-surface rtl:translate-x-1/2"
            style={{ insetInlineStart: `${String(x)}%`, bottom: `${String(100 - y)}%` }}
          />
        ))}
      </div>
      <ol className="col-start-2 mt-3 flex">
        {daily.map((day) => {
          // Each point is the 24 hours from `since`, the last one ending
          // now, so it is named after the day it ends.
          const until = new Date(Date.parse(day.since) + DAY).toISOString();
          const label = `${formatDateTime(day.since, tag)} – ${formatDateTime(until, tag)}: ${formatNumber(day.count, tag)}`;

          return (
            <li key={day.since} title={label} className="flex min-w-0 flex-1 flex-col items-center text-center">
              <span className="sr-only">{label}</span>
              <span aria-hidden="true" className="text-xs font-semibold text-ink tabular-nums">
                {formatNumber(day.count, tag)}
              </span>
              <span aria-hidden="true" className="truncate text-xs text-muted">
                {formatDate(until, tag)}
              </span>
            </li>
          );
        })}
      </ol>
    </div>
  );
}

function More({ to, children }: { to: string; children: ReactNode }) {
  return (
    <Link to={to} className="inline-flex shrink-0 items-center gap-1 text-sm font-semibold text-accent hover:underline">
      {children}
      <Glyph name="arrow" className="size-4" />
    </Link>
  );
}

/** A term and its value on one line, in a list of them. */
function Row({ term, children }: { term: string; children: ReactNode }) {
  return (
    <div className="flex items-start justify-between gap-4 border-t border-line py-3 first:border-t-0 first:pt-0">
      <dt className="text-sm text-muted">{term}</dt>
      <dd className="text-end text-sm font-semibold text-ink">{children}</dd>
    </div>
  );
}

export function DashboardPage() {
  const { t, tag } = useI18n();
  const can = useCan();
  const dashboard = useDashboard();
  const data = dashboard.data;

  return (
    <>
      <PageHeading
        title={t('dashboard.title')}
        intro={t('dashboard.intro')}
        aside={
          data !== undefined && (
            <span className="inline-flex items-center gap-2 rounded-xl border border-line bg-surface px-3.5 py-2 text-sm font-semibold text-ink shadow-card">
              <Glyph name="calendar" className="size-4 text-muted" />
              {t('dashboard.period', { days: data.stats.days })}
            </span>
          )
        }
      />
      {dashboard.isPending && <Loading />}
      {dashboard.isError && (
        <ErrorNotice
          error={dashboard.error}
          onRetry={() => {
            void dashboard.refetch();
          }}
        />
      )}
      {data !== undefined && (
        <div className="grid gap-5 lg:grid-cols-3">
          <div className="grid gap-5 sm:grid-cols-3 lg:col-span-3">
            {ACTIONS.map((entry) => (
              <Kpi key={entry.action} stats={data.stats} entry={entry} />
            ))}
          </div>
          <Card
            title={t('dashboard.daily')}
            intro={t('dashboard.dailyTotal', {
              count: formatNumber(
                data.stats.daily.reduce((sum, day) => sum + day.count, 0),
                tag,
              ),
            })}
            className="lg:col-span-2"
          >
            {data.stats.daily.every((day) => day.count === 0) ? (
              <Empty icon="check">{t('dashboard.dailyEmpty')}</Empty>
            ) : (
              <Daily daily={data.stats.daily} />
            )}
          </Card>
          <Card title={t('dashboard.rules')} action={<More to="/rules">{t('dashboard.viewRules')}</More>}>
            <dl>
              {RULE_TYPES.map(({ type, tone }) => (
                <div key={type} className="flex items-center justify-between gap-3 border-t border-line py-3 first:border-t-0 first:pt-0">
                  <dt>
                    <Badge tone={tone}>{t(`ruleType.${type}`)}</Badge>
                  </dt>
                  <dd className="text-xl font-bold text-ink tabular-nums">{formatNumber(data.stats.rules[type], tag)}</dd>
                </div>
              ))}
            </dl>
          </Card>
          <Card
            title={t('dashboard.setup')}
            className="lg:col-span-3"
            action={<More to="/settings">{t('dashboard.viewSettings')}</More>}
          >
            <div className="grid gap-x-10 md:grid-cols-2">
              <dl>
                <Row term={t('dashboard.enabled')}>
                  <Badge tone={data.status.enabled ? 'good' : 'bad'}>{t(data.status.enabled ? 'dashboard.on' : 'dashboard.off')}</Badge>
                </Row>
                <Row term={t('dashboard.logging')}>
                  <Badge tone={data.status.logs ? 'good' : 'warn'}>{t(data.status.logs ? 'dashboard.on' : 'dashboard.off')}</Badge>
                </Row>
                <Row term={t('dashboard.temporaryBan')}>
                  {data.status.temporary_ban_seconds === null
                    ? t('dashboard.off')
                    : formatSeconds(data.status.temporary_ban_seconds, tag)}
                </Row>
                <Row term={t('dashboard.escalation')}>{t(data.status.escalation === true ? 'dashboard.on' : 'dashboard.off')}</Row>
                <Row term={t('dashboard.captcha')}>
                  <code className="font-mono">{data.status.captcha_driver ?? t('common.none')}</code>
                </Row>
              </dl>
              <dl className="mt-3 border-t border-line pt-3 md:mt-0 md:border-t-0 md:pt-0">
                <dt className="text-sm text-muted">{t('dashboard.stages')}</dt>
                <dd className="mt-3">
                  <ol className="flex flex-wrap gap-2">
                    {data.status.stages.map((stage, index) => {
                      const labelKey = Object.hasOwn(BUILTIN_STAGE_KEYS, stage) ? BUILTIN_STAGE_KEYS[stage] : undefined;

                      return (
                        <li
                          key={`${stage}-${String(index)}`}
                          className="inline-flex items-center gap-2 rounded-lg bg-subtle px-2.5 py-1 text-xs ring-1 ring-line ring-inset"
                        >
                          <span className="font-semibold text-muted tabular-nums">{index + 1}</span>
                          {labelKey !== undefined ? (
                            <span className="font-medium text-ink">{t(labelKey)}</span>
                          ) : (
                            <code className="font-mono text-ink">{stage}</code>
                          )}
                        </li>
                      );
                    })}
                  </ol>
                </dd>
              </dl>
            </div>
          </Card>
          {can('edge:view') && <EdgeCard className="lg:col-span-3" action={<More to="/edge">{t('dashboard.viewEdge')}</More>} />}
          <p className="text-end text-xs text-muted lg:col-span-3">
            {t('dashboard.updated', { time: formatDateTime(data.stats.generated_at, tag) })}
          </p>
        </div>
      )}
    </>
  );
}
