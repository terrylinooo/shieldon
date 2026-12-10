import { useId, useState, type SyntheticEvent } from 'react';
import { ApiError } from '../api/client';
import { useLogs } from '../api/queries';
import { REASONS, type LogAction, type LogFilters, type Reason } from '../api/types';
import { PageHeading } from '../components/Layout';
import {
  Badge,
  Button,
  Card,
  ErrorNotice,
  inputClass,
  labelClass,
  Loading,
  Notice,
  Pagination,
  tableClass,
  tdClass,
  thClass,
} from '../components/ui';
import { formatDateTime, localInputToIso } from '../format';
import { useI18n } from '../i18n';

const ACTIONS: LogAction[] = ['deny', 'challenge', 'queue'];
const ACTION_TONE = { allow: 'good', deny: 'bad', challenge: 'warn', queue: 'neutral' } as const;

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
        <form onSubmit={apply} className="grid items-end gap-3 sm:grid-cols-3 lg:grid-cols-6">
          <div>
            <label htmlFor={`${id}-ip`} className={labelClass}>
              {t('logs.ip')}
            </label>
            <input {...field('ip')} className={inputClass} spellCheck={false} autoComplete="off" />
          </div>
          <div>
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
          <div>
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
          <div>
            <label htmlFor={`${id}-since`} className={labelClass}>
              {t('logs.since')}
            </label>
            <input {...field('since')} type="datetime-local" className={inputClass} />
          </div>
          <div>
            <label htmlFor={`${id}-until`} className={labelClass}>
              {t('logs.until')}
            </label>
            <input {...field('until')} type="datetime-local" className={inputClass} />
          </div>
          <div className="flex gap-2">
            <Button type="submit" variant="primary">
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
      <Card className="mt-4">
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
        {logs.data !== undefined && logs.data.data.length === 0 && <p className="text-sm">{t('logs.empty')}</p>}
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
                    <th scope="col" className={thClass}>
                      {t('logs.colUserAgent')}
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {logs.data.data.map((entry, index) => (
                    <tr key={entry.id ?? `${entry.occurred_at}-${String(index)}`}>
                      <td className={`${tdClass} whitespace-nowrap`}>{formatDateTime(entry.occurred_at, tag)}</td>
                      <td className={`${tdClass} font-mono`}>{entry.ip}</td>
                      <td className={tdClass}>
                        <Badge tone={ACTION_TONE[entry.action]}>{t(`action.${entry.action}`)}</Badge>
                      </td>
                      <td className={tdClass}>
                        {entry.reason === null ? t('common.none') : t(`reason.${entry.reason}`)}
                        {entry.detail !== null && (
                          <span className="block text-xs text-slate-600 dark:text-slate-400">{entry.detail}</span>
                        )}
                      </td>
                      <td className={`${tdClass} max-w-xs break-all font-mono text-xs`}>
                        {entry.method} {entry.path}
                      </td>
                      <td className={`${tdClass} max-w-xs break-all text-xs`}>{entry.user_agent}</td>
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
