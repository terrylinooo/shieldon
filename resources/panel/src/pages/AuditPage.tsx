import { useId, useState, type SyntheticEvent } from 'react';
import { ApiError } from '../api/client';
import { useAudit } from '../api/queries';
import { AUDIT_EVENTS, AUDIT_RESOURCES, type AuditEntry, type AuditFilters } from '../api/types';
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
  tableClass,
  tdClass,
  thClass,
} from '../components/ui';
import { formatDateTime, localInputToIso } from '../format';
import { useI18n, type I18n } from '../i18n';

interface Draft {
  actor: string;
  resource: string;
  event: string;
  since: string;
  until: string;
}

const EMPTY: Draft = { actor: '', resource: '', event: '', since: '', until: '' };

function toFilters(draft: Draft): AuditFilters {
  const filters: AuditFilters = {};
  const since = localInputToIso(draft.since);
  const until = localInputToIso(draft.until);

  if (draft.actor.trim() !== '') filters.actor = draft.actor.trim();
  if (draft.resource !== '') filters.resource = draft.resource;
  if (draft.event !== '') filters.event = draft.event;
  if (since !== undefined) filters.since = since;
  if (until !== undefined) filters.until = until;

  return filters;
}

/** The times the server writes: ISO 8601 in UTC. */
const ISO_TIME = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(Z|[+-]\d{2}:\d{2})$/;

/** A recorded value as text: lists joined, times in the reader's zone, anything else but text as JSON. */
function show(value: unknown, i18n: I18n): string {
  if (value === null || value === undefined || value === '') return i18n.t('common.none');
  if (typeof value === 'boolean') return i18n.t(value ? 'audit.yes' : 'audit.no');
  if (Array.isArray(value)) return value.length === 0 ? i18n.t('common.none') : value.map((item) => show(item, i18n)).join(', ');
  if (typeof value === 'string') return ISO_TIME.test(value) ? formatDateTime(value, i18n.tag) : value;

  return JSON.stringify(value);
}

function eventLabel(event: string, i18n: I18n): string {
  return i18n.maybe(`audit.event.${event}`) ?? event;
}

function resourceLabel(resource: string, i18n: I18n): string {
  return i18n.maybe(`audit.resource.${resource}`) ?? i18n.maybe(`resource.${resource}`) ?? resource;
}

/**
 * What changed: each key recorded, with its value before and after when
 * it changed, its one value otherwise (added, removed or kept).
 */
function Changes({ entry }: { entry: AuditEntry }) {
  const i18n = useI18n();
  const before = entry.before ?? {};
  const after = entry.after ?? {};
  const keys = [...new Set([...Object.keys(before), ...Object.keys(after)])];

  return (
    <details className="group">
      <summary className="cursor-pointer text-xs font-semibold text-accent hover:underline">{i18n.t('audit.details')}</summary>
      <dl className="mt-2 space-y-1.5 text-xs">
        {keys.map((key) => (
          <div key={key}>
            <dt className="font-mono text-muted">{i18n.maybe(`setting.${key}`) ?? key}</dt>
            <dd className="break-all font-mono">
              {entry.before !== null && entry.after !== null && JSON.stringify(before[key]) !== JSON.stringify(after[key]) ? (
                <>
                  <span className="text-muted line-through decoration-muted/60">{show(before[key], i18n)}</span>
                  <span aria-hidden="true" className="px-1.5 text-muted">
                    →
                  </span>
                  <span className="sr-only"> {i18n.t('audit.becomes')} </span>
                  <span>{show(after[key], i18n)}</span>
                </>
              ) : (
                // Added, removed, or the same before and after.
                show(entry.after === null ? before[key] : after[key], i18n)
              )}
            </dd>
          </div>
        ))}
      </dl>
    </details>
  );
}

function Actor({ entry }: { entry: AuditEntry }) {
  const { t } = useI18n();

  return (
    <>
      <span className="font-semibold">{entry.actor.name}</span>
      {entry.actor.type !== 'account' && <span className="mt-0.5 block text-xs text-muted">{t(`audit.actor.${entry.actor.type}`)}</span>}
    </>
  );
}

export function AuditPage() {
  const i18n = useI18n();
  const { t, tag } = i18n;
  const id = useId();
  const [draft, setDraft] = useState<Draft>(EMPTY);
  const [filters, setFilters] = useState<AuditFilters>({});
  const [page, setPage] = useState(1);
  const audit = useAudit({ ...filters, page });
  const events = AUDIT_EVENTS.filter((event) => draft.resource === '' || event.startsWith(`${draft.resource}.`));

  const field = (name: keyof Draft) => ({
    id: `${id}-${name}`,
    value: draft[name],
    onChange: (event: { target: { value: string } }) => {
      const value = event.target.value;
      // An event of another area would find nothing: picking an area lets it go.
      const keepEvent = name !== 'resource' || value === '' || draft.event.startsWith(`${value}.`);
      setDraft({ ...draft, [name]: value, ...(keepEvent ? {} : { event: '' }) });
    },
  });

  const apply = (event: SyntheticEvent) => {
    event.preventDefault();
    setFilters(toFilters(draft));
    setPage(1);
  };

  const invalid = audit.error instanceof ApiError && audit.error.status === 422 ? audit.error : null;

  return (
    <>
      <PageHeading title={t('audit.title')} intro={t('audit.intro')} />
      <Card title={t('logs.filters')}>
        <form onSubmit={apply} className="grid items-end gap-4 sm:grid-cols-2 lg:grid-cols-12">
          <div className="lg:col-span-4">
            <label htmlFor={`${id}-actor`} className={labelClass}>
              {t('audit.actor')}
            </label>
            <input {...field('actor')} className={inputClass} spellCheck={false} autoComplete="off" />
          </div>
          <div className="lg:col-span-3">
            <label htmlFor={`${id}-resource`} className={labelClass}>
              {t('audit.resource')}
            </label>
            <select {...field('resource')} className={inputClass}>
              <option value="">{t('logs.any')}</option>
              {AUDIT_RESOURCES.map((resource) => (
                <option key={resource} value={resource}>
                  {resourceLabel(resource, i18n)}
                </option>
              ))}
            </select>
          </div>
          <div className="lg:col-span-5">
            <label htmlFor={`${id}-event`} className={labelClass}>
              {t('audit.event')}
            </label>
            <select {...field('event')} className={inputClass}>
              <option value="">{t('logs.any')}</option>
              {events.map((event) => (
                <option key={event} value={event}>
                  {eventLabel(event, i18n)}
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
        title={t('audit.caption')}
        className="mt-6"
        action={audit.data !== undefined && <Badge tone="info">{t('common.total', { count: audit.data.meta.total })}</Badge>}
      >
        {(audit.isPending || audit.isError) && (
          <div className="px-5 pb-5 sm:px-6">
            {audit.isPending && <Loading />}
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
            {audit.isError && invalid === null && (
              <ErrorNotice
                error={audit.error}
                onRetry={() => {
                  void audit.refetch();
                }}
              />
            )}
          </div>
        )}
        {audit.data !== undefined && audit.data.data.length === 0 && <Empty icon="audit">{t('audit.empty')}</Empty>}
        {audit.data !== undefined && audit.data.data.length > 0 && (
          <>
            <div className="overflow-x-auto">
              <table className={tableClass}>
                <caption className="sr-only">{t('audit.caption')}</caption>
                <thead>
                  <tr>
                    <th scope="col" className={thClass}>
                      {t('logs.colTime')}
                    </th>
                    <th scope="col" className={thClass}>
                      {t('audit.colActor')}
                    </th>
                    <th scope="col" className={thClass}>
                      {t('audit.colEvent')}
                    </th>
                    <th scope="col" className={thClass}>
                      {t('audit.colChanges')}
                    </th>
                    <th scope="col" className={`${thClass} hidden lg:table-cell`}>
                      {t('audit.colFrom')}
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {audit.data.data.map((entry) => (
                    <tr key={entry.id} className={rowClass}>
                      <td className={`${tdClass} min-w-24 text-muted xl:whitespace-nowrap`}>{formatDateTime(entry.created_at, tag)}</td>
                      <td className={`${tdClass} min-w-28 wrap-break-word`}>
                        <Actor entry={entry} />
                      </td>
                      <td className={`${tdClass} min-w-40`}>
                        <Badge tone={entry.event.endsWith('_failed') ? 'bad' : 'neutral'}>{eventLabel(entry.event, i18n)}</Badge>
                        <span className="mt-1 block text-xs text-muted">{resourceLabel(entry.resource, i18n)}</span>
                        {entry.target !== null && <span className="mt-0.5 block break-all font-mono text-xs">{entry.target}</span>}
                      </td>
                      <td className={`${tdClass} max-w-sm min-w-40`}>
                        {entry.before === null && entry.after === null ? (
                          <span className="text-muted">{t('common.none')}</span>
                        ) : (
                          <Changes entry={entry} />
                        )}
                        {/* Narrower screens drop the address column and show it here. */}
                        <span className={`mt-1.5 block text-xs text-muted lg:hidden ${entry.ip === null ? '' : 'font-mono'}`}>
                          {entry.ip ?? t('audit.server')}
                        </span>
                      </td>
                      <td className={`${tdClass} hidden max-w-xs lg:table-cell`}>
                        <span className={entry.ip === null ? 'block text-muted' : 'block font-mono text-[13px]'}>{entry.ip ?? t('audit.server')}</span>
                        {/* One line, the whole of it in the tooltip, so a long one does not make the row tall. */}
                        {entry.user_agent !== null && (
                          <span title={entry.user_agent} className="mt-0.5 block max-w-64 truncate text-xs text-muted">
                            {entry.user_agent}
                          </span>
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <Pagination
              page={audit.data.meta.page}
              lastPage={audit.data.meta.last_page}
              total={audit.data.meta.total}
              onPage={setPage}
            />
          </>
        )}
      </Card>
    </>
  );
}
