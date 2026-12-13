import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useId, useState, type SyntheticEvent } from 'react';
import { Link, useParams } from 'react-router';
import { ApiError } from '../api/client';
import { useApi } from '../api/context';
import { useCan } from '../auth';
import { keys, useBlocklist } from '../api/queries';
import type { BlocklistItem, BlocklistPage, BlocklistView } from '../api/types';
import { providerTitle } from '../components/Edge';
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
  type Tone,
} from '../components/ui';
import { formatDateTime, formatNumber } from '../format';
import { useI18n } from '../i18n';

type Message = { tone: 'success' | 'error'; text: string } | null;

const STATUS_TONE: Record<BlocklistItem['status'], Tone> = {
  kept: 'good',
  removing: 'warn',
  pending: 'info',
  excluded: 'neutral',
};

const VIEWS: BlocklistView[] = ['held', 'pending', 'excluded'];

/** A held or pending entry that stands for a ban can be taken off the edge. */
function removable(item: BlocklistItem): boolean {
  return item.rule !== null && (item.status === 'kept' || item.status === 'pending');
}

/** Invalidate everything a change of bans or of never_block shows. */
function useRefresh() {
  const queries = useQueryClient();

  return async () => {
    await queries.invalidateQueries({ queryKey: keys.allBlocklists });
    await queries.invalidateQueries({ queryKey: keys.allRules });
    await queries.invalidateQueries({ queryKey: keys.edge });
    await queries.invalidateQueries({ queryKey: keys.dashboard });
    await queries.invalidateQueries({ queryKey: keys.settings });
  };
}

function AddAddress({ onDone }: { onDone: (message: Message) => void }) {
  const { t } = useI18n();
  const api = useApi();
  const refresh = useRefresh();
  const errorMessage = useErrorMessage();
  const id = useId();
  const [ip, setIp] = useState('');
  const [error, setError] = useState<string | null>(null);

  const ban = useMutation({
    mutationFn: () => api.banOnEdge(ip.trim()),
    onSuccess: async (result) => {
      await refresh();
      setIp('');
      setError(null);
      onDone({
        tone: 'success',
        text: `${t('blocklist.banned', { ip: result.data.ip })} ${t(result.sync_on_change ? 'blocklist.syncSoon' : 'blocklist.syncLater')}`,
      });
    },
    onError: (failure) => {
      if (failure instanceof ApiError && failure.status === 422) {
        setError(failure.field('ip') ?? failure.message);
      } else {
        setError(failure instanceof ApiError && failure.status === 409 ? failure.message : errorMessage(failure));
      }
    },
  });

  const submit = (event: SyntheticEvent) => {
    event.preventDefault();
    ban.mutate();
  };

  return (
    <Card title={t('blocklist.add')} intro={t('blocklist.addIntro')}>
      <form onSubmit={submit} noValidate className="flex flex-wrap items-start gap-3">
        <div className="min-w-0 flex-1 sm:max-w-sm">
          <label htmlFor={`${id}-ip`} className={labelClass}>
            {t('rules.ip')}
          </label>
          <input
            id={`${id}-ip`}
            className={`${inputClass} font-mono`}
            value={ip}
            required
            autoComplete="off"
            spellCheck={false}
            aria-invalid={error !== null}
            aria-describedby={`${id}-hint${error === null ? '' : ` ${id}-error`}`}
            onChange={(event) => {
              setIp(event.target.value);
            }}
          />
          <p id={`${id}-hint`} className={hintClass}>
            {t('blocklist.addHint')}
          </p>
          {error !== null && (
            <p id={`${id}-error`} className={errorClass}>
              {error}
            </p>
          )}
        </div>
        <Button type="submit" variant="primary" className="sm:mt-7" disabled={ban.isPending}>
          <Glyph name="plus" className="size-4" />
          {t('blocklist.addButton')}
        </Button>
      </form>
    </Card>
  );
}

function RemoveAddresses({
  addresses,
  onDone,
  onCancel,
}: {
  addresses: string[];
  onDone: (message: Message) => void;
  onCancel: () => void;
}) {
  const { t, tag } = useI18n();
  const api = useApi();
  const refresh = useRefresh();
  const errorMessage = useErrorMessage();
  const id = useId();
  const [keepBan, setKeepBan] = useState(false);

  const remove = useMutation({
    mutationFn: () => api.removeFromEdge(addresses, keepBan),
    onSettled: refresh,
    onSuccess: (result) => {
      const missing = (result.missing ?? []).length;
      const done = keepBan
        ? t('blocklist.keptOff', { count: formatNumber((result.kept_off as string[]).length, tag) })
        : `${t('blocklist.lifted', { count: formatNumber((result.lifted as string[]).length, tag) })}${
            missing > 0 ? ` ${t('blocklist.missing', { count: formatNumber(missing, tag) })}` : ''
          }`;
      onDone({ tone: 'success', text: `${done} ${t(result.sync_on_change ? 'blocklist.syncSoon' : 'blocklist.syncLater')}` });
    },
    onError: (failure) => {
      onDone({
        tone: 'error',
        text: failure instanceof ApiError && failure.status === 422 ? Object.values(failure.errors).flat().join(' ') : errorMessage(failure),
      });
    },
  });

  return (
    <div className="px-5 pb-5 sm:px-6">
      <Confirm
        label={t('blocklist.remove')}
        pending={remove.isPending}
        onConfirm={() => {
          remove.mutate();
        }}
        onCancel={onCancel}
      >
        <p>{t('blocklist.removeQuestion', { count: formatNumber(addresses.length, tag), list: addresses.slice(0, 5).join(', ') })}</p>
        <fieldset className="mt-2 grid gap-1.5 text-ink">
          <legend className="sr-only">{t('blocklist.removeHow')}</legend>
          <label className="flex items-start gap-2 font-normal">
            <input
              type="radio"
              name={`${id}-how`}
              className="mt-1"
              checked={!keepBan}
              onChange={() => {
                setKeepBan(false);
              }}
            />
            <span>{t('blocklist.lift')}</span>
          </label>
          <label className="flex items-start gap-2 font-normal">
            <input
              type="radio"
              name={`${id}-how`}
              className="mt-1"
              checked={keepBan}
              onChange={() => {
                setKeepBan(true);
              }}
            />
            <span>
              {t('blocklist.keepBan')}
              <span className="mt-0.5 block text-xs text-muted">{t('blocklist.keepBanNote')}</span>
            </span>
          </label>
        </fieldset>
      </Confirm>
    </div>
  );
}

function SyncState({ meta }: { meta: BlocklistPage['meta'] }) {
  const { t, tag } = useI18n();
  const waiting = meta.counts.pending + meta.counts.removing;

  return (
    <div className="mb-5 flex flex-wrap items-center gap-2 text-sm text-muted">
      <span>
        {meta.sync === null
          ? t('blocklist.neverSynced')
          : t('blocklist.lastSync', { time: formatDateTime(meta.sync.synced_at, tag) })}
      </span>
      {meta.sync !== null && !meta.sync.succeeded && <Badge tone="bad">{t('edge.failed')}</Badge>}
      {meta.dry_run && <Badge tone="warn">{t('edge.dryRun')}</Badge>}
      {waiting > 0 && <Badge tone="info">{t('blocklist.waiting', { count: formatNumber(waiting, tag) })}</Badge>}
      {meta.sync_queued && <Badge tone="info">{t('blocklist.queued')}</Badge>}
      {meta.over_cap > 0 && <Badge tone="warn">{t('edge.overCap', { count: formatNumber(meta.over_cap, tag) })}</Badge>}
    </div>
  );
}

export function EdgeBlocklistPage() {
  const { t, tag } = useI18n();
  const { provider = '' } = useParams();
  const can = useCan();
  const canDelete = can('edge:delete');
  const filterId = useId();
  const [view, setView] = useState<BlocklistView>('held');
  const [search, setSearch] = useState('');
  const [applied, setApplied] = useState<string | undefined>(undefined);
  const [page, setPage] = useState(1);
  const [selected, setSelected] = useState<string[]>([]);
  const [removing, setRemoving] = useState<string[] | null>(null);
  const [message, setMessage] = useState<Message>(null);
  const list = useBlocklist(provider, { view, search: applied, page });
  const data = list.data;
  const name = data?.meta.provider ?? providerTitle(provider);
  const invalid = list.error instanceof ApiError && list.error.status === 422 ? list.error : null;
  const selectable = (data?.data ?? []).filter((item) => canDelete && removable(item)).map((item) => (item.rule as { ip: string }).ip);
  const allSelected = selectable.length > 0 && selectable.every((ip) => selected.includes(ip));

  const start = () => {
    setSelected([]);
    setRemoving(null);
    setPage(1);
  };

  const done = (next: Message) => {
    setRemoving(null);
    setSelected([]);
    setMessage(next);
  };

  return (
    <>
      <PageHeading
        title={t('blocklist.title', { provider: name })}
        intro={t('blocklist.intro')}
        aside={
          <Link to="/edge" className={linkClass}>
            {t('blocklist.back')}
          </Link>
        }
      />
      {data !== undefined && <SyncState meta={data.meta} />}
      <div className="mb-5 empty:mb-0" aria-live="polite">
        {message !== null && <Notice tone={message.tone}>{message.text}</Notice>}
      </div>
      {can('edge:create') && <AddAddress onDone={setMessage} />}
      <Card flush title={t('blocklist.list')} intro={t('blocklist.listIntro')} className={can('edge:create') ? 'mt-6' : ''}>
        <div className="flex flex-wrap items-end justify-between gap-3 px-5 pb-5 sm:px-6">
          <div role="group" aria-label={t('blocklist.show')} className="flex flex-wrap gap-2">
            {VIEWS.map((item) => (
              <Button
                key={item}
                small
                variant={item === view ? 'primary' : 'secondary'}
                aria-pressed={item === view}
                onClick={() => {
                  setView(item);
                  start();
                }}
              >
                {t(`blocklist.view.${item}`)}{' '}
                {data !== undefined && <span className="tabular-nums opacity-80">{formatNumber(data.meta.counts[item], tag)}</span>}
              </Button>
            ))}
          </div>
          <form
            role="search"
            className="flex min-w-0 flex-1 flex-wrap items-end justify-end gap-3"
            onSubmit={(event) => {
              event.preventDefault();
              setApplied(search.trim() === '' ? undefined : search.trim());
              start();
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
        </div>
        {view === 'held' && data !== undefined && data.meta.counts.removing > 0 && (
          <p className="px-5 pb-4 text-sm text-warn sm:px-6">{t('blocklist.removingNote', { count: formatNumber(data.meta.counts.removing, tag) })}</p>
        )}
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
          <RemoveAddresses
            addresses={removing}
            onDone={done}
            onCancel={() => {
              setRemoving(null);
            }}
          />
        )}
        {(list.isPending || list.isError) && (
          <div className="px-5 pb-5 sm:px-6">
            {list.isPending && <Loading />}
            {invalid !== null && <Notice tone="error">{Object.values(invalid.errors).flat().join(' ')}</Notice>}
            {list.isError && invalid === null && (
              <ErrorNotice
                error={list.error}
                onRetry={() => {
                  void list.refetch();
                }}
              />
            )}
          </div>
        )}
        {data !== undefined && data.data.length === 0 && <Empty icon="edge">{t(`blocklist.empty.${view}`)}</Empty>}
        {data !== undefined && data.data.length > 0 && (
          <>
            <div className="overflow-x-auto">
              <table className={tableClass}>
                <caption className="sr-only">{t('blocklist.caption', { provider: name })}</caption>
                <thead>
                  <tr>
                    <th scope="col" className={`${thClass} w-10`}>
                      <input
                        type="checkbox"
                        aria-label={t('blocklist.selectAll')}
                        disabled={selectable.length === 0}
                        checked={allSelected}
                        onChange={() => {
                          setSelected(allSelected ? [] : selectable);
                        }}
                      />
                    </th>
                    <th scope="col" className={thClass}>
                      {t('blocklist.colAddress')}
                    </th>
                    <th scope="col" className={thClass}>
                      {t('blocklist.colStatus')}
                    </th>
                    <th scope="col" className={thClass}>
                      {t('blocklist.colBan')}
                    </th>
                    <th scope="col" className={thClass}>
                      {t('rules.colActions')}
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {data.data.map((item) => {
                    const ip = item.rule?.ip;
                    const canRemove = canDelete && removable(item);

                    return (
                      <tr key={item.cidr} className={rowClass}>
                        <td className={tdClass}>
                          {canRemove && (
                            <input
                              type="checkbox"
                              aria-label={t('blocklist.select', { address: item.address })}
                              checked={selected.includes(ip as string)}
                              onChange={(event) => {
                                setSelected(event.target.checked ? [...selected, ip as string] : selected.filter((other) => other !== ip));
                              }}
                            />
                          )}
                        </td>
                        <th scope="row" className={`${tdClass} whitespace-nowrap font-mono text-[13px] font-medium`}>
                          {item.cidr}
                        </th>
                        <td className={tdClass}>
                          <span className="inline-flex flex-col items-start gap-1">
                            <Badge tone={STATUS_TONE[item.status]}>{t(`blocklist.status.${item.status}`)}</Badge>
                            {item.reason !== null && <span className="text-xs text-muted">{t(`edge.reason.${item.reason}`)}</span>}
                          </span>
                        </td>
                        <td className={tdClass}>
                          {item.rule === null ? (
                            <span className="text-muted">{t('blocklist.noRule')}</span>
                          ) : (
                            <span className="flex flex-col gap-0.5">
                              <span>{t(`reason.${item.rule.reason}`)}</span>
                              <span className="text-xs text-muted">{t('blocklist.since', { time: formatDateTime(item.rule.created_at, tag) })}</span>
                              <Link to={`/rules?ip=${encodeURIComponent(item.rule.ip)}`} className={`${linkClass} text-xs`}>
                                {t('blocklist.viewRule')}
                              </Link>
                            </span>
                          )}
                        </td>
                        <td className={tdClass}>
                          {canRemove && (
                            <Button
                              small
                              aria-label={t('blocklist.removeOne', { address: item.address })}
                              onClick={() => {
                                setRemoving([ip as string]);
                              }}
                            >
                              {t('blocklist.remove')}
                            </Button>
                          )}
                        </td>
                      </tr>
                    );
                  })}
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
