import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useId, useState, type SyntheticEvent } from 'react';
import { Link, useParams } from 'react-router';
import { ApiError } from '../api/client';
import { useApi } from '../api/context';
import { useCan } from '../auth';
import { keys, useEdgeRangeList } from '../api/queries';
import type { EdgeRangeCheck, EdgeRangesSummary } from '../api/types';
import { RangesSource } from '../components/EdgeRanges';
import { PageHeading } from '../components/Layout';
import { Glyph } from '../components/icons';
import {
  Badge,
  Button,
  Card,
  Confirm,
  Empty,
  errorClass,
  ErrorNotice,
  hintClass,
  inputClass,
  labelClass,
  linkClass,
  Loading,
  Notice,
  Pagination,
  rowClass,
  tableClass,
  tdClass,
  thClass,
  useErrorMessage,
} from '../components/ui';
import { formatNumber } from '../format';
import { useI18n } from '../i18n';

type Message = { tone: 'success' | 'error'; text: string } | null;

/** What went wrong with a change of the ranges: the server's reason for a refusal. */
function useChangeError() {
  const errorMessage = useErrorMessage();

  return (failure: unknown): string =>
    failure instanceof ApiError && failure.status === 422
      ? Object.values(failure.errors).flat().join(' ')
      : failure instanceof ApiError && failure.status === 502
        ? failure.message
        : errorMessage(failure);
}

function useRefreshRanges() {
  const queries = useQueryClient();

  return async () => {
    await queries.invalidateQueries({ queryKey: keys.edgeRanges });
  };
}

function Summary({ edge, onDone }: { edge: EdgeRangesSummary; onDone: (message: Message) => void }) {
  const { t, tag } = useI18n();
  const can = useCan();
  const api = useApi();
  const refresh = useRefreshRanges();
  const changeError = useChangeError();
  const [asking, setAsking] = useState<'refresh' | 'reset' | null>(null);

  const change = useMutation({
    mutationFn: (what: 'refresh' | 'reset') => (what === 'refresh' ? api.refreshEdgeRanges(edge.edge) : api.resetEdgeRanges(edge.edge)),
    onSettled: refresh,
    onSuccess: (_result, what) => {
      setAsking(null);
      onDone({ tone: 'success', text: t(what === 'refresh' ? 'ranges.refreshDone' : 'ranges.resetDone', { edge: edge.label }) });
    },
    onError: (failure) => {
      setAsking(null);
      onDone({ tone: 'error', text: changeError(failure) });
    },
  });

  return (
    <Card title={t('ranges.summary')} intro={t('ranges.summaryIntro')}>
      <dl className="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
        <div>
          <dt className="font-semibold text-ink">{t('ranges.preset')}</dt>
          <dd className="mt-1">
            {edge.active ? <Badge tone="good">{t('ranges.active')}</Badge> : <span className="text-muted">{t('ranges.notActive')}</span>}
          </dd>
        </div>
        <div>
          <dt className="font-semibold text-ink">{t('ranges.colSource')}</dt>
          <dd className="mt-1 text-muted">
            <RangesSource edge={edge} />
            <a href={edge.source} target="_blank" rel="noreferrer" className={`${linkClass} mt-0.5 block break-all text-xs`}>
              {edge.source}
            </a>
          </dd>
        </div>
        <div>
          <dt className="font-semibold text-ink">IPv4</dt>
          <dd className="mt-1 tabular-nums">{formatNumber(edge.ipv4, tag)}</dd>
        </div>
        <div>
          <dt className="font-semibold text-ink">IPv6</dt>
          <dd className="mt-1 tabular-nums">{formatNumber(edge.ipv6, tag)}</dd>
        </div>
      </dl>
      {edge.problem !== null && <p className="mt-4 text-sm font-medium text-bad">{t('ranges.problem', { message: edge.problem })}</p>}
      <p className="mt-4 text-xs text-muted">{t('ranges.editNote')}</p>
      {can('edge:update') && (
        <div className="mt-4 flex flex-wrap items-center gap-3 border-t border-line pt-4">
          {asking === null ? (
            <>
              {edge.refreshable ? (
                <Button
                  small
                  onClick={() => {
                    setAsking('refresh');
                  }}
                >
                  {t('ranges.refresh', { edge: edge.label })}
                </Button>
              ) : (
                <p className="text-xs text-muted">{t(edge.published === null ? 'ranges.noList' : 'ranges.manualList', { edge: edge.label })}</p>
              )}
              {(edge.refreshed || edge.problem !== null) && (
                <Button
                  small
                  onClick={() => {
                    setAsking('reset');
                  }}
                >
                  {t('ranges.reset')}
                </Button>
              )}
            </>
          ) : (
            <Confirm
              label={t(asking === 'refresh' ? 'ranges.refresh' : 'ranges.reset', { edge: edge.label })}
              pending={change.isPending}
              onConfirm={() => {
                change.mutate(asking);
              }}
              onCancel={() => {
                setAsking(null);
              }}
            >
              {t(asking === 'refresh' ? 'ranges.confirmRefresh' : 'ranges.confirmReset', { edge: edge.label })}
            </Confirm>
          )}
        </div>
      )}
    </Card>
  );
}

function CheckAddress({ edge }: { edge: EdgeRangesSummary }) {
  const { t } = useI18n();
  const api = useApi();
  const changeError = useChangeError();
  const id = useId();
  const [ip, setIp] = useState('');
  const [result, setResult] = useState<EdgeRangeCheck | null>(null);
  const [error, setError] = useState<string | null>(null);

  const check = useMutation({
    mutationFn: () => api.checkEdgeRange(edge.edge, ip.trim()),
    onSuccess: (answer) => {
      setResult(answer);
      setError(null);
    },
    onError: (failure) => {
      setResult(null);
      setError(changeError(failure));
    },
  });

  const submit = (event: SyntheticEvent) => {
    event.preventDefault();
    check.mutate();
  };

  return (
    <Card title={t('ranges.check')} intro={t('ranges.checkIntro', { edge: edge.label })}>
      <form onSubmit={submit} noValidate className="flex flex-wrap items-end gap-3">
        <div className="min-w-0 flex-1">
          <label htmlFor={`${id}-ip`} className={labelClass}>
            {t('rules.ip')}
          </label>
          <input
            id={`${id}-ip`}
            className={`${inputClass} font-mono`}
            value={ip}
            autoComplete="off"
            spellCheck={false}
            aria-invalid={error !== null}
            onChange={(event) => {
              setIp(event.target.value);
            }}
          />
        </div>
        <Button type="submit" disabled={check.isPending}>
          {t('ranges.checkButton')}
        </Button>
      </form>
      <div aria-live="polite">
        {error !== null && <p className={errorClass}>{error}</p>}
        {result !== null && (
          <p className={`mt-3 text-sm font-medium ${result.inside ? 'text-good' : 'text-ink'}`}>
            {result.inside
              ? t('ranges.inside', { ip: result.ip, edge: edge.label, range: result.range as string })
              : t('ranges.outside', { ip: result.ip, edge: edge.label })}
          </p>
        )}
      </div>
    </Card>
  );
}

function AddRanges({ edge, onDone }: { edge: EdgeRangesSummary; onDone: (message: Message) => void }) {
  const { t, tag } = useI18n();
  const api = useApi();
  const refresh = useRefreshRanges();
  const changeError = useChangeError();
  const id = useId();
  const [text, setText] = useState('');
  const [error, setError] = useState<string | null>(null);
  const ranges = text
    .split(/[\s,]+/)
    .map((range) => range.trim())
    .filter((range) => range !== '');

  const add = useMutation({
    mutationFn: () => api.addEdgeRanges(edge.edge, ranges),
    onSuccess: async (result) => {
      await refresh();
      setText('');
      setError(null);
      onDone({ tone: 'success', text: t('ranges.added', { count: formatNumber(result.added, tag), edge: edge.label }) });
    },
    onError: (failure) => {
      setError(changeError(failure));
    },
  });

  const submit = (event: SyntheticEvent) => {
    event.preventDefault();
    add.mutate();
  };

  return (
    <Card title={t('ranges.add')} intro={t('ranges.addIntro')}>
      <form onSubmit={submit} noValidate className="grid gap-3">
        <div>
          <label htmlFor={`${id}-ranges`} className={labelClass}>
            {t('ranges.addLabel')}
          </label>
          <textarea
            id={`${id}-ranges`}
            rows={3}
            className={`${inputClass} font-mono`}
            value={text}
            spellCheck={false}
            aria-invalid={error !== null}
            aria-describedby={`${id}-hint`}
            onChange={(event) => {
              setText(event.target.value);
            }}
          />
          <p id={`${id}-hint`} className={hintClass}>
            {t('ranges.addHint')}
          </p>
          {error !== null && <p className={errorClass}>{error}</p>}
        </div>
        <div>
          <Button type="submit" variant="primary" disabled={add.isPending || ranges.length === 0}>
            <Glyph name="plus" className="size-4" />
            {t('ranges.addButton')}
          </Button>
        </div>
      </form>
    </Card>
  );
}

export function EdgeRangesPage() {
  const can = useCan();
  const canDelete = can('edge:delete');
  const { t, tag, maybe } = useI18n();
  const { edge: name = '' } = useParams();
  const api = useApi();
  const refresh = useRefreshRanges();
  const changeError = useChangeError();
  const filterId = useId();
  const [search, setSearch] = useState('');
  const [applied, setApplied] = useState<string | undefined>(undefined);
  const [page, setPage] = useState(1);
  const [selected, setSelected] = useState<string[]>([]);
  const [removing, setRemoving] = useState<string[] | null>(null);
  const [message, setMessage] = useState<Message>(null);
  const list = useEdgeRangeList(name, { search: applied, page });
  const data = list.data;
  const edge = data?.meta.edge;
  const label = edge?.label ?? maybe(`proxy.${name}`) ?? name;
  const shown = data?.data ?? [];
  const allSelected = shown.length > 0 && shown.every((range) => selected.includes(range));

  const remove = useMutation({
    mutationFn: (ranges: string[]) => api.removeEdgeRanges(name, ranges),
    onSettled: refresh,
    onSuccess: (result) => {
      setMessage({ tone: 'success', text: t('ranges.removed', { count: formatNumber(result.removed, tag), edge: label }) });
    },
    onError: (failure) => {
      setMessage({ tone: 'error', text: changeError(failure) });
    },
    onMutate: () => {
      setRemoving(null);
      setSelected([]);
    },
  });

  return (
    <>
      <PageHeading
        title={t('ranges.title', { edge: label })}
        intro={t('ranges.intro')}
        aside={
          <Link to="/edge" className={linkClass}>
            {t('blocklist.back')}
          </Link>
        }
      />
      <div className="mb-5 empty:mb-0" aria-live="polite">
        {message !== null && <Notice tone={message.tone}>{message.text}</Notice>}
      </div>
      {edge !== undefined && (
        <div className="grid gap-5 lg:grid-cols-2">
          <div className="lg:col-span-2">
            <Summary edge={edge} onDone={setMessage} />
          </div>
          <CheckAddress edge={edge} />
          {can('edge:create') && <AddRanges edge={edge} onDone={setMessage} />}
        </div>
      )}
      <Card flush title={t('ranges.list')} className="mt-6">
        <form
          role="search"
          className="flex flex-wrap items-end gap-3 px-5 pb-5 sm:px-6"
          onSubmit={(event) => {
            event.preventDefault();
            setApplied(search.trim() === '' ? undefined : search.trim());
            setSelected([]);
            setPage(1);
          }}
        >
          <div className="min-w-0 flex-1 sm:max-w-xs">
            <label htmlFor={`${filterId}-search`} className={labelClass}>
              {t('blocklist.search')}
            </label>
            <input
              id={`${filterId}-search`}
              type="search"
              className={`${inputClass} font-mono`}
              value={search}
              spellCheck={false}
              onChange={(event) => {
                setSearch(event.target.value);
              }}
            />
          </div>
          <Button type="submit">
            <Glyph name="search" className="size-4" />
            {t('rules.find')}
          </Button>
        </form>
        {selected.length > 0 && removing === null && (
          <div className="flex flex-wrap items-center gap-3 px-5 pb-4 text-sm sm:px-6">
            <span className="font-semibold text-ink">{t('blocklist.selected', { count: formatNumber(selected.length, tag) })}</span>
            <Button
              small
              variant="danger"
              onClick={() => {
                setRemoving(selected);
              }}
            >
              {t('blocklist.removeSelected')}
            </Button>
            <Button
              small
              onClick={() => {
                setSelected([]);
              }}
            >
              {t('blocklist.clear')}
            </Button>
          </div>
        )}
        {removing !== null && (
          <div className="px-5 pb-5 sm:px-6">
            <Confirm
              label={t('ranges.remove')}
              pending={remove.isPending}
              onConfirm={() => {
                remove.mutate(removing);
              }}
              onCancel={() => {
                setRemoving(null);
              }}
            >
              {t('ranges.confirmRemove', { count: formatNumber(removing.length, tag), edge: label, list: removing.slice(0, 5).join(', ') })}
            </Confirm>
          </div>
        )}
        {(list.isPending || list.isError) && (
          <div className="px-5 pb-5 sm:px-6">
            {list.isPending && <Loading />}
            {list.isError && (
              <ErrorNotice
                error={list.error}
                onRetry={() => {
                  void list.refetch();
                }}
              />
            )}
          </div>
        )}
        {data !== undefined && shown.length === 0 && <Empty icon="edge">{t('ranges.empty')}</Empty>}
        {data !== undefined && shown.length > 0 && (
          <>
            <div className="overflow-x-auto">
              <table className={tableClass}>
                <caption className="sr-only">{t('ranges.list')}</caption>
                <thead>
                  <tr>
                    <th scope="col" className={`${thClass} w-10`}>
                      {canDelete && (
                        <input
                          type="checkbox"
                          aria-label={t('blocklist.selectAll')}
                          checked={allSelected}
                          onChange={() => {
                            setSelected(allSelected ? [] : shown);
                          }}
                        />
                      )}
                    </th>
                    <th scope="col" className={thClass}>
                      {t('ranges.colRange')}
                    </th>
                    <th scope="col" className={thClass}>
                      {t('rules.colActions')}
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {shown.map((range) => (
                    <tr key={range} className={rowClass}>
                      <td className={tdClass}>
                        {canDelete && (
                          <input
                            type="checkbox"
                            aria-label={t('blocklist.select', { address: range })}
                            checked={selected.includes(range)}
                            onChange={(event) => {
                              setSelected(event.target.checked ? [...selected, range] : selected.filter((other) => other !== range));
                            }}
                          />
                        )}
                      </td>
                      <th scope="row" className={`${tdClass} font-mono text-[13px] font-medium`}>
                        {range}
                      </th>
                      <td className={tdClass}>
                        {canDelete && (
                          <Button
                            small
                            aria-label={t('blocklist.removeOne', { address: range })}
                            onClick={() => {
                              setRemoving([range]);
                            }}
                          >
                            {t('blocklist.remove')}
                          </Button>
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <Pagination
              page={data.meta.page}
              lastPage={data.meta.last_page}
              total={data.meta.total}
              onPage={(next) => {
                setSelected([]);
                setPage(next);
              }}
            />
          </>
        )}
      </Card>
    </>
  );
}
