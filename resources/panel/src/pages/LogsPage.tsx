import { useId, useState, type SyntheticEvent } from 'react';
import { ApiError } from '../api/client';
import { useLogs } from '../api/queries';
import { REASONS, type LogAction, type LogFilters, type Reason } from '../api/types';
import { Glyph } from '../components/icons';
import { PageHeading } from '../components/Layout';
import {
  Badge,
  Button,
  Card,
  Empty,
  ErrorNotice,
  inputClass,
  labelClass,
  Loading,
  Notice,
  Pagination,
  rowClass,
  PathText,
  tableClass,
  tdClass,
  thClass,
} from '../components/ui';
import { formatDateTime, localInputToIso } from '../format';
import { useI18n } from '../i18n';

const ACTIONS: LogAction[] = ['deny', 'challenge', 'queue'];
const ACTION_TONE = { allow: 'good', deny: 'bad', challenge: 'warn', queue: 'info' } as const;

interface Draft {
  ip: string;
  action: string;
  reason: string;
  since: string;
  until: string;
}

const EMPTY: Draft = { ip: '', action: '', reason: '', since: '', until: '' };

function toFilters(draft: Draft): LogFilters {
  const filters: LogFilters = {};
  const since = localInputToIso(draft.since);
  const until = localInputToIso(draft.until);

  if (draft.ip.trim() !== '') filters.ip = draft.ip.trim();
  if (draft.action !== '') filters.action = draft.action as LogAction;
  if (draft.reason !== '') filters.reason = draft.reason as Reason;
  if (since !== undefined) filters.since = since;
  if (until !== undefined) filters.until = until;

  return filters;
}

export function LogsPage() {
  const { t, tag } = useI18n();
  const id = useId();
  const [draft, setDraft] = useState<Draft>(EMPTY);
  const [filters, setFilters] = useState<LogFilters>({});
  const [page, setPage] = useState(1);
  const logs = useLogs({ ...filters, page });

  const field = (name: keyof Draft) => ({
    id: `${id}-${name}`,
    value: draft[name],
    onChange: (event: { target: { value: string } }) => {
      setDraft({ ...draft, [name]: event.target.value });
    },
  });

  const apply = (event: SyntheticEvent) => {
    event.preventDefault();
    setFilters(toFilters(draft));
    setPage(1);
  };

  const invalid = logs.error instanceof ApiError && logs.error.status === 422 ? logs.error : null;

  return (
    <>
      <PageHeading title={t('logs.title')} intro={t('logs.intro')} />
      <Card title={t('logs.filters')}>
        <form onSubmit={apply} className="grid items-end gap-4 sm:grid-cols-2 lg:grid-cols-12">
          <div className="lg:col-span-4">
            <label htmlFor={`${id}-ip`} className={labelClass}>
              {t('logs.ip')}
            </label>
            <input {...field('ip')} className={`${inputClass} font-mono`} spellCheck={false} autoComplete="off" placeholder="203.0.113.7" />
          </div>
          <div className="lg:col-span-3">
            <label htmlFor={`${id}-action`} className={labelClass}>
              {t('logs.action')}
            </label>
            <select {...field('action')} className={inputClass}>
              <option value="">{t('logs.any')}</option>
              {ACTIONS.map((action) => (
                <option key={action} value={action}>
                  {t(`action.${action}`)}
                </option>
              ))}
            </select>
          </div>
          <div className="lg:col-span-5">
            <label htmlFor={`${id}-reason`} className={labelClass}>
              {t('logs.reason')}
            </label>
            <select {...field('reason')} className={inputClass}>
              <option value="">{t('logs.any')}</option>
              {REASONS.map((reason) => (
                <option key={reason} value={reason}>
                  {t(`reason.${reason}`)}
                </option>
              ))}
            </select>
          </div>
          <div className="lg:col-span-4">
            <label htmlFor={`${id}-since`} className={labelClass}>
              {t('logs.since')}
            </label>
            <input {...field('since')} type="datetime-local" className={inputClass} />
          </div>
          <div className="lg:col-span-4">
            <label htmlFor={`${id}-until`} className={labelClass}>
              {t('logs.until')}
            </label>
            <input {...field('until')} type="datetime-local" className={inputClass} />
          </div>
          <div className="flex justify-end gap-2 sm:col-span-2 lg:col-span-4">
            <Button type="submit" variant="primary">
              <Glyph name="search" className="size-4" />
              {t('logs.apply')}
            </Button>
            <Button
              onClick={() => {
                setDraft(EMPTY);
                setFilters({});
                setPage(1);
              }}
            >
              {t('logs.clear')}
            </Button>
          </div>
        </form>
      </Card>
      <Card
        flush
        title={t('logs.caption')}
        className="mt-6"
        action={logs.data !== undefined && <Badge tone="info">{t('common.total', { count: logs.data.meta.total })}</Badge>}
      >
        {(logs.isPending || logs.isError) && (
          <div className="px-5 pb-5 sm:px-6">
            {logs.isPending && <Loading />}
            {invalid !== null && (
              <Notice tone="error">
                <ul>
                  {Object.values(invalid.errors)
                    .flat()
                    .map((message) => (
                      <li key={message}>{message}</li>
                    ))}
                </ul>
              </Notice>
            )}
            {logs.isError && invalid === null && (
              <ErrorNotice
                error={logs.error}
                onRetry={() => {
                  void logs.refetch();
                }}
              />
            )}
          </div>
        )}
        {logs.data !== undefined && logs.data.data.length === 0 && <Empty icon="logs">{t('logs.empty')}</Empty>}
        {logs.data !== undefined && logs.data.data.length > 0 && (
          <>
            <div className="overflow-x-auto">
              <table className={tableClass}>
                <caption className="sr-only">{t('logs.caption')}</caption>
                <thead>
                  <tr>
                    <th scope="col" className={thClass}>
                      {t('logs.colTime')}
                    </th>
                    <th scope="col" className={thClass}>
                      {t('logs.colIp')}
                    </th>
                    <th scope="col" className={thClass}>
                      {t('logs.colAction')}
                    </th>
                    <th scope="col" className={thClass}>
                      {t('logs.colReason')}
                    </th>
                    <th scope="col" className={thClass}>
                      {t('logs.colRequest')}
                    </th>
                    <th scope="col" className={`${thClass} hidden xl:table-cell`}>
                      {t('logs.colUserAgent')}
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {logs.data.data.map((entry, index) => (
                    <tr key={entry.id ?? `${entry.occurred_at}-${String(index)}`} className={rowClass}>
                      <td className={`${tdClass} min-w-24 text-muted xl:whitespace-nowrap`}>{formatDateTime(entry.occurred_at, tag)}</td>
                      <td className={`${tdClass} whitespace-nowrap font-mono text-[13px]`}>{entry.ip}</td>
                      <td className={tdClass}>
                        <Badge tone={ACTION_TONE[entry.action]}>{t(`action.${entry.action}`)}</Badge>
                      </td>
                      <td className={`${tdClass} min-w-36`}>
                        {entry.reason === null ? t('common.none') : t(`reason.${entry.reason}`)}
                        {/* Capped, so a long explanation wraps rather than squeezing the request and user agent. */}
                        {entry.detail !== null && (
                          <span className="mt-0.5 block max-w-sm font-mono text-xs wrap-anywhere text-muted">{entry.detail}</span>
                        )}
                      </td>
                      <td className={`${tdClass} max-w-xs min-w-44 font-mono text-xs wrap-break-word`}>
                        <span className="me-1.5 rounded-md bg-subtle px-1.5 py-0.5 text-[11px] font-bold text-muted ring-1 ring-line ring-inset">
                          {entry.method}
                        </span>{' '}
                        <PathText path={entry.path} />
                        {/* Narrower screens drop the user agent column and show it here. */}
                        <span className="mt-1 block font-sans text-muted xl:hidden">{entry.user_agent}</span>
                      </td>
                      <td className={`${tdClass} hidden max-w-xs min-w-40 text-xs wrap-anywhere text-muted xl:table-cell`}>
                        {/* Three lines at most; the whole of it in the tooltip. */}
                        <span title={entry.user_agent} className="line-clamp-3">
                          {entry.user_agent}
                        </span>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <Pagination
              page={logs.data.meta.page}
              lastPage={logs.data.meta.last_page}
              total={logs.data.meta.total}
              onPage={setPage}
            />
          </>
        )}
      </Card>
    </>
  );
}
