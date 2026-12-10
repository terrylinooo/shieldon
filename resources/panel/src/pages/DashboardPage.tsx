import { useDashboard } from '../api/queries';
import type { ActionCounts, Dashboard } from '../api/types';
import { PageHeading } from '../components/Layout';
import { Badge, Card, ErrorNotice, Loading } from '../components/ui';
import { formatDate, formatDateTime, formatNumber, formatSeconds } from '../format';
import { useI18n } from '../i18n';

const ACTIONS = ['deny', 'challenge', 'queue'] as const;
const RULE_TYPES = ['allow', 'deny', 'temporary_deny'] as const;

function Counts({ title, counts }: { title: string; counts: ActionCounts }) {
  const { t, tag } = useI18n();

  return (
    <Card title={title}>
      <dl className="grid grid-cols-3 gap-2">
        {ACTIONS.map((action) => (
          <div key={action}>
            <dt className="text-xs text-slate-600 dark:text-slate-400">{t(`action.${action}`)}</dt>
            <dd className="text-2xl font-bold">{formatNumber(counts[action], tag)}</dd>
          </div>
        ))}
      </dl>
    </Card>
  );
}

const DAY = 86_400_000;

function Daily({ daily }: { daily: Dashboard['stats']['daily'] }) {
  const { tag } = useI18n();
  const max = Math.max(1, ...daily.map((day) => day.count));

  return (
    <ol className="flex h-40 items-end gap-2">
      {daily.map((day) => {
        // Each bar is the 24 hours from `since`, the last one ending now,
        // so it is named after the day it ends.
        const until = new Date(Date.parse(day.since) + DAY).toISOString();
        const label = `${formatDateTime(day.since, tag) ?? ''} – ${formatDateTime(until, tag) ?? ''}: ${formatNumber(day.count, tag)}`;

        return (
          <li key={day.since} title={label} className="flex h-full flex-1 flex-col items-center justify-end gap-1">
            <span className="sr-only">{label}</span>
            <span aria-hidden="true" className="text-xs">
              {formatNumber(day.count, tag)}
            </span>
            <span
              aria-hidden="true"
              className="w-full rounded-t bg-blue-700 dark:bg-blue-300"
              style={{ height: `${Math.max(2, (day.count / max) * 100)}%` }}
            />
            <span aria-hidden="true" className="text-xs text-slate-600 dark:text-slate-400">
              {formatDate(until, tag)}
            </span>
          </li>
        );
      })}
    </ol>
  );
}

export function DashboardPage() {
  const { t, tag } = useI18n();
  const dashboard = useDashboard();

  return (
    <>
      <PageHeading title={t('dashboard.title')} />
      {dashboard.isPending && <Loading />}
      {dashboard.isError && (
        <ErrorNotice
          error={dashboard.error}
          onRetry={() => {
            void dashboard.refetch();
          }}
        />
      )}
      {dashboard.data !== undefined && (
        <div className="grid gap-4 md:grid-cols-2">
          <Card title={t('dashboard.rules')}>
            <dl className="grid grid-cols-3 gap-2">
              {RULE_TYPES.map((type) => (
                <div key={type}>
                  <dt className="text-xs text-slate-600 dark:text-slate-400">{t(`ruleType.${type}`)}</dt>
                  <dd className="text-2xl font-bold">{formatNumber(dashboard.data.stats.rules[type], tag)}</dd>
                </div>
              ))}
            </dl>
          </Card>
          <Counts title={t('dashboard.lastDay')} counts={dashboard.data.stats.last_day} />
          <Counts title={t('dashboard.period', { days: dashboard.data.stats.days })} counts={dashboard.data.stats.period} />
          <Card title={t('dashboard.daily')}>
            {dashboard.data.stats.daily.every((day) => day.count === 0) ? (
              <p className="text-sm">{t('dashboard.dailyEmpty')}</p>
            ) : (
              <Daily daily={dashboard.data.stats.daily} />
            )}
          </Card>
          <Card title={t('dashboard.setup')} className="md:col-span-2">
            <dl className="grid gap-3 text-sm sm:grid-cols-2">
              <div>
                <dt className="font-semibold">{t('dashboard.enabled')}</dt>
                <dd>
                  <Badge tone={dashboard.data.status.enabled ? 'good' : 'bad'}>
                    {t(dashboard.data.status.enabled ? 'dashboard.on' : 'dashboard.off')}
                  </Badge>
                </dd>
              </div>
              <div>
                <dt className="font-semibold">{t('dashboard.logging')}</dt>
                <dd>
                  <Badge tone={dashboard.data.status.logs ? 'good' : 'warn'}>
                    {t(dashboard.data.status.logs ? 'dashboard.on' : 'dashboard.off')}
                  </Badge>
                </dd>
              </div>
              <div>
                <dt className="font-semibold">{t('dashboard.temporaryBan')}</dt>
                <dd>
                  {dashboard.data.status.temporary_ban_seconds === null
                    ? t('dashboard.off')
                    : formatSeconds(dashboard.data.status.temporary_ban_seconds, tag)}
                </dd>
              </div>
              <div>
                <dt className="font-semibold">{t('dashboard.escalation')}</dt>
                <dd>{t(dashboard.data.status.escalation === true ? 'dashboard.on' : 'dashboard.off')}</dd>
              </div>
              <div>
                <dt className="font-semibold">{t('dashboard.captcha')}</dt>
                <dd>
                  <code>{dashboard.data.status.captcha_driver ?? t('common.none')}</code>
                </dd>
              </div>
              <div>
                <dt className="font-semibold">{t('dashboard.stages')}</dt>
                <dd>
                  <ol className="list-inside list-decimal">
                    {dashboard.data.status.stages.map((stage, index) => (
                      <li key={`${stage}-${String(index)}`}>
                        <code>{stage}</code>
                      </li>
                    ))}
                  </ol>
                </dd>
              </div>
            </dl>
            <p className="mt-4 text-xs text-slate-600 dark:text-slate-400">
              {t('dashboard.updated', { time: formatDateTime(dashboard.data.stats.generated_at, tag) ?? '' })}
            </p>
          </Card>
        </div>
      )}
    </>
  );
}
