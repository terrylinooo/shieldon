import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useEffect, useId, useRef, useState, type SyntheticEvent } from 'react';
import { useSearchParams } from 'react-router';
import { ApiError } from '../api/client';
import { useApi } from '../api/context';
import { keys, useRules } from '../api/queries';
import type { Rule, RuleInput, RuleType } from '../api/types';
import { useCan } from '../auth';
import { EdgeBadge } from '../components/Edge';
import { PageHeading } from '../components/Layout';
import { Glyph } from '../components/icons';
import {
  Badge,
  Button,
  Card,
  Empty,
  errorClass,
  ErrorNotice,
  hintClass,
  inputClass,
  labelClass,
  Loading,
  Notice,
  Pagination,
  rowClass,
  tableClass,
  tdClass,
  thClass,
  useErrorMessage,
} from '../components/ui';
import { formatDateTime } from '../format';
import { useI18n } from '../i18n';
import type { MessageKey } from '../i18n/en';

const DURATIONS: { seconds: number | null; label: MessageKey }[] = [
  { seconds: null, label: 'rules.forever' },
  { seconds: 3_600, label: 'rules.hour' },
  { seconds: 86_400, label: 'rules.day' },
  { seconds: 604_800, label: 'rules.week' },
  { seconds: 2_592_000, label: 'rules.month' },
];

const TYPE_TONE = { allow: 'good', deny: 'bad', temporary_deny: 'warn' } as const;

type Message = { tone: 'success' | 'error'; text: string } | null;

/** The duration option that keeps the expiry of the rule edited. */
const KEEP = 'keep';

/**
 * The seconds from now to an expiry, counted when the form is sent rather
 * than when the rules were loaded, so a form left open does not push the
 * expiry back. At least one: the server refuses a duration of zero.
 */
function secondsUntil(expiresAt: string): number {
  return Math.max(1, Math.ceil((Date.parse(expiresAt) - Date.now()) / 1000));
}

function RuleForm({
  editing,
  onDone,
  onCancel,
}: {
  editing: Rule | null;
  onDone: (message: Message) => void;
  onCancel: () => void;
}) {
  const { t, tag } = useI18n();
  const api = useApi();
  const queries = useQueryClient();
  const errorMessage = useErrorMessage();
  const id = useId();
  const [ip, setIp] = useState(editing?.ip ?? '');
  const [type, setType] = useState<RuleInput['type']>(editing?.type === 'allow' ? 'allow' : 'deny');
  // A rule that expires keeps its expiry unless another duration is
  // picked, so changing only its type does not make it last for good.
  const keepUntil = editing !== null && (editing.seconds_left ?? 0) > 0 ? editing.expires_at : null;
  const [duration, setDuration] = useState(keepUntil === null ? '' : KEEP);
  const [errors, setErrors] = useState<Partial<Record<'ip' | 'type' | 'seconds', string>>>({});
  const [failure, setFailure] = useState<string | null>(null);
  const ipField = useRef<HTMLInputElement>(null);
  const heading = useRef<HTMLHeadingElement>(null);

  // The form is mounted again for each rule edited: take the keyboard to it.
  useEffect(() => {
    if (editing !== null) {
      heading.current?.focus();
    }
  }, [editing]);

  const save = useMutation({
    mutationFn: (input: RuleInput) => (editing === null ? api.createRule(ip.trim(), input) : api.updateRule(editing.ip, input)),
    onSuccess: async (result) => {
      await queries.invalidateQueries({ queryKey: keys.allRules });
      await queries.invalidateQueries({ queryKey: keys.dashboard });
      await queries.invalidateQueries({ queryKey: keys.edge });
      setIp('');
      setDuration('');
      setErrors({});
      setFailure(null);
      onDone({ tone: 'success', text: t('rules.saved', { ip: result.data.ip }) });
    },
    onError: (error) => {
      if (error instanceof ApiError && error.status === 422) {
        const fields: Partial<Record<'ip' | 'type' | 'seconds', string>> = {};

        for (const field of ['ip', 'type', 'seconds'] as const) {
          const text = error.field(field);

          if (text !== undefined) {
            fields[field] = text;
          }
        }

        setErrors(fields);
        setFailure(null);
        ipField.current?.focus();
      } else if (error instanceof ApiError && error.status === 409) {
        setErrors({});
        setFailure(t('rules.exists', { ip: ip.trim() }));
      } else {
        setErrors({});
        setFailure(errorMessage(error));
      }
    },
  });

  const submit = (event: SyntheticEvent) => {
    event.preventDefault();
    const seconds = keepUntil !== null && duration === KEEP ? secondsUntil(keepUntil) : duration === '' ? null : Number(duration);
    save.mutate({ type, seconds });
  };

  const describedBy = (field: 'ip' | 'type' | 'seconds', hint?: string) =>
    [hint, errors[field] === undefined ? undefined : `${id}-${field}-error`].filter(Boolean).join(' ') || undefined;

  return (
    <Card title={editing === null ? t('rules.add') : t('rules.edit', { ip: editing.ip })} headingRef={heading}>
      <form onSubmit={submit} noValidate className="grid items-start gap-4 sm:grid-cols-3 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,1fr)_auto]">
        <div>
          <label htmlFor={`${id}-ip`} className={labelClass}>
            {t('rules.ip')}
          </label>
          <input
            ref={ipField}
            id={`${id}-ip`}
            className={`${inputClass} font-mono`}
            value={editing?.ip ?? ip}
            readOnly={editing !== null}
            required
            autoComplete="off"
            spellCheck={false}
            aria-invalid={errors.ip !== undefined}
            aria-describedby={describedBy('ip', `${id}-ip-hint`)}
            onChange={(event) => {
              setIp(event.target.value);
            }}
          />
          <p id={`${id}-ip-hint`} className={hintClass}>
            {t('rules.ipHint')}
          </p>
          {errors.ip !== undefined && (
            <p id={`${id}-ip-error`} className={errorClass}>
              {errors.ip}
            </p>
          )}
        </div>
        <div>
          <label htmlFor={`${id}-type`} className={labelClass}>
            {t('rules.type')}
          </label>
          <select
            id={`${id}-type`}
            className={inputClass}
            value={type}
            aria-invalid={errors.type !== undefined}
            aria-describedby={describedBy('type', editing?.type === 'temporary_deny' ? `${id}-type-hint` : undefined)}
            onChange={(event) => {
              setType(event.target.value === 'allow' ? 'allow' : 'deny');
            }}
          >
            <option value="deny">{t('rules.typeDeny')}</option>
            <option value="allow">{t('rules.typeAllow')}</option>
          </select>
          {editing?.type === 'temporary_deny' && (
            <p id={`${id}-type-hint`} className={hintClass}>
              {t('rules.temporaryHint')}
            </p>
          )}
          {errors.type !== undefined && (
            <p id={`${id}-type-error`} className={errorClass}>
              {errors.type}
            </p>
          )}
        </div>
        <div>
          <label htmlFor={`${id}-seconds`} className={labelClass}>
            {t('rules.duration')}
          </label>
          <select
            id={`${id}-seconds`}
            className={inputClass}
            value={duration}
            aria-invalid={errors.seconds !== undefined}
            aria-describedby={describedBy('seconds')}
            onChange={(event) => {
              setDuration(event.target.value);
            }}
          >
            {keepUntil !== null && <option value={KEEP}>{t('rules.keep', { time: formatDateTime(keepUntil, tag) })}</option>}
            {DURATIONS.map((option) => (
              <option key={option.label} value={option.seconds === null ? '' : String(option.seconds)}>
                {t(option.label)}
              </option>
            ))}
          </select>
          {errors.seconds !== undefined && (
            <p id={`${id}-seconds-error`} className={errorClass}>
              {errors.seconds}
            </p>
          )}
        </div>
        <div className="flex gap-2 sm:col-span-3 lg:col-span-1 lg:pt-7">
          <Button type="submit" variant="primary" disabled={save.isPending}>
            {editing === null && <Glyph name="plus" className="size-4" />}
            {editing === null ? t('rules.create') : t('rules.update')}
          </Button>
          {editing !== null && <Button onClick={onCancel}>{t('common.cancel')}</Button>}
        </div>
      </form>
      {failure !== null && (
        <div className="mt-4">
          <Notice tone="error">{failure}</Notice>
        </div>
      )}
    </Card>
  );
}

function DeleteButton({
  rule,
  onDone,
  onRemoved,
}: {
  rule: Rule;
  onDone: (message: Message) => void;
  onRemoved: (message: Message) => void;
}) {
  const { t } = useI18n();
  const api = useApi();
  const queries = useQueryClient();
  const errorMessage = useErrorMessage();
  const [confirming, setConfirming] = useState(false);
  const label = rule.type === 'allow' ? t('rules.revoke') : t('rules.lift');

  const remove = useMutation({
    mutationFn: () => api.deleteRule(rule.ip),
    onSettled: async () => {
      await queries.invalidateQueries({ queryKey: keys.allRules });
      await queries.invalidateQueries({ queryKey: keys.dashboard });
      await queries.invalidateQueries({ queryKey: keys.edge });
    },
    onSuccess: () => {
      onRemoved({ tone: 'success', text: t('rules.deleted', { ip: rule.ip }) });
    },
    onError: (error) => {
      onDone({
        tone: 'error',
        text: error instanceof ApiError && error.status === 404 ? t('errors.notFound') : errorMessage(error),
      });
    },
  });

  if (!confirming) {
    return (
      <Button
        small
        onClick={() => {
          setConfirming(true);
        }}
      >
        {label}
      </Button>
    );
  }

  return (
    <span
      role="group"
      aria-label={label}
      className="inline-flex flex-wrap items-center gap-2 rounded-xl bg-bad-soft px-3 py-1.5 whitespace-normal text-bad"
    >
      <span className="font-medium">{t(rule.type === 'allow' ? 'rules.confirmRevoke' : 'rules.confirmLift', { ip: rule.ip })}</span>
      <Button
        small
        variant="danger"
        autoFocus
        disabled={remove.isPending}
        onClick={() => {
          remove.mutate();
        }}
      >
        {t('common.confirm')}
      </Button>
      <Button
        small
        onClick={() => {
          setConfirming(false);
        }}
      >
        {t('common.cancel')}
      </Button>
    </span>
  );
}

export function RulesPage() {
  const { t, tag } = useI18n();
  const can = useCan();
  const [type, setType] = useState<RuleType | undefined>(undefined);
  // A link from another page (an edge provider's blocklist) can name the address: ?ip=
  const [params] = useSearchParams();
  const [search, setSearch] = useState(params.get('ip') ?? '');
  const [ip, setIp] = useState<string | undefined>(params.get('ip') ?? undefined);
  const [page, setPage] = useState(1);
  const [editing, setEditing] = useState<Rule | null>(null);
  const [message, setMessage] = useState<Message>(null);
  const rules = useRules({ type, ip, page });
  const filterId = useId();
  const notice = useRef<HTMLDivElement>(null);
  const invalid = rules.error instanceof ApiError && rules.error.status === 422 ? rules.error : null;

  const done = (next: Message) => {
    setEditing(null);
    setMessage(next);
  };

  // A row removed or a form closed takes the focused button with it: put
  // focus on the message that says what happened instead of the page.
  useEffect(() => {
    if (message !== null && (document.activeElement === null || document.activeElement === document.body)) {
      notice.current?.focus();
    }
  }, [message]);

  // Removing the only rule of a page would leave that page empty, with no
  // way to page back: go to the page before it.
  const removed = (next: Message) => {
    done(next);

    if (rules.data?.data.length === 1 && page > 1) {
      setPage(page - 1);
    }
  };

  return (
    <>
      <PageHeading title={t('rules.title')} intro={t('rules.intro')} />
      <div ref={notice} tabIndex={-1} className="mb-5 empty:mb-0 focus:outline-none" aria-live="polite">
        {message !== null && <Notice tone={message.tone}>{message.text}</Notice>}
      </div>
      {(editing !== null || can('rules:create')) && (
        <RuleForm
          key={editing?.ip ?? 'new'}
          editing={editing}
          onDone={done}
          onCancel={() => {
            setEditing(null);
          }}
        />
      )}
      <Card
        flush
        title={t('rules.caption')}
        className={can('rules:create') ? 'mt-6' : ''}
        action={rules.data !== undefined && <Badge tone="info">{t('common.total', { count: rules.data.meta.total })}</Badge>}
      >
        <form
          role="search"
          className="flex flex-wrap items-end gap-3 px-5 pb-5 sm:px-6"
          onSubmit={(event) => {
            event.preventDefault();
            setIp(search.trim() === '' ? undefined : search.trim());
            setPage(1);
          }}
        >
          <div className="w-full sm:w-48">
            <label htmlFor={`${filterId}-type`} className={labelClass}>
              {t('rules.show')}
            </label>
            <select
              id={`${filterId}-type`}
              className={inputClass}
              value={type ?? ''}
              onChange={(event) => {
                setType(event.target.value === '' ? undefined : (event.target.value as RuleType));
                setPage(1);
              }}
            >
              <option value="">{t('rules.all')}</option>
              <option value="allow">{t('ruleType.allow')}</option>
              <option value="deny">{t('ruleType.deny')}</option>
              <option value="temporary_deny">{t('ruleType.temporary_deny')}</option>
            </select>
          </div>
          <div className="min-w-0 flex-1 sm:max-w-sm">
            <label htmlFor={`${filterId}-ip`} className={labelClass}>
              {t('rules.search')}
            </label>
            <input
              id={`${filterId}-ip`}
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
        {(rules.isPending || rules.isError) && (
          <div className="px-5 pb-5 sm:px-6">
            {rules.isPending && <Loading />}
            {invalid !== null && <Notice tone="error">{Object.values(invalid.errors).flat().join(' ')}</Notice>}
            {rules.isError && invalid === null && (
              <ErrorNotice
                error={rules.error}
                onRetry={() => {
                  void rules.refetch();
                }}
              />
            )}
          </div>
        )}
        {rules.data !== undefined && rules.data.data.length === 0 && <Empty icon="rules">{t('rules.empty')}</Empty>}
        {rules.data !== undefined && rules.data.data.length > 0 && (
          <>
            <div className="overflow-x-auto">
              <table className={tableClass}>
                <caption className="sr-only">{t('rules.caption')}</caption>
                <thead>
                  <tr>
                    <th scope="col" className={thClass}>
                      {t('rules.colIp')}
                    </th>
                    <th scope="col" className={thClass}>
                      {t('rules.colType')}
                    </th>
                    <th scope="col" className={thClass}>
                      {t('rules.colReason')}
                    </th>
                    <th scope="col" className={`${thClass} hidden xl:table-cell`}>
                      {t('rules.colCreated')}
                    </th>
                    <th scope="col" className={thClass}>
                      {t('rules.colExpires')}
                    </th>
                    <th scope="col" className={`${thClass} hidden xl:table-cell`}>
                      {t('rules.colAttempts')}
                    </th>
                    <th scope="col" className={thClass}>
                      {t('rules.colActions')}
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {rules.data.data.map((rule) => (
                    <tr key={rule.ip} className={rowClass}>
                      <th scope="row" className={`${tdClass} whitespace-nowrap font-mono text-[13px] font-medium`}>
                        {rule.ip}
                      </th>
                      <td className={tdClass}>
                        <span className="inline-flex flex-col items-start gap-1.5">
                          <Badge tone={TYPE_TONE[rule.type]}>{t(`ruleType.${rule.type}`)}</Badge>
                          {rule.edge != null && <EdgeBadge edge={rule.edge} />}
                        </span>
                      </td>
                      <td className={tdClass}>{t(`reason.${rule.reason}`)}</td>
                      <td className={`${tdClass} hidden min-w-24 text-muted xl:table-cell min-[90rem]:whitespace-nowrap`}>{formatDateTime(rule.created_at, tag)}</td>
                      <td className={`${tdClass} min-w-24 text-muted min-[90rem]:whitespace-nowrap`}>
                        {rule.expires_at === null ? t('common.never') : formatDateTime(rule.expires_at, tag)}
                      </td>
                      <td className={`${tdClass} hidden tabular-nums xl:table-cell`}>{rule.attempts}</td>
                      <td className={tdClass}>
                        <span className="inline-flex flex-wrap gap-2 min-[90rem]:flex-nowrap">
                          {can('rules:update') && (
                            <Button
                              small
                              onClick={() => {
                                setEditing(rule);
                                setMessage(null);
                              }}
                              aria-label={`${t('common.edit')} ${rule.ip}`}
                            >
                              {t('common.edit')}
                            </Button>
                          )}
                          {can('rules:delete') && <DeleteButton rule={rule} onDone={done} onRemoved={removed} />}
                        </span>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <Pagination
              page={rules.data.meta.page}
              lastPage={rules.data.meta.last_page}
              total={rules.data.meta.total}
              onPage={setPage}
            />
          </>
        )}
      </Card>
    </>
  );
}
