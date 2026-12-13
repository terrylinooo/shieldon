import { useQueryClient } from '@tanstack/react-query';
import { useId, useState, type SyntheticEvent } from 'react';
import { ApiError } from '../api/client';
import { useApi } from '../api/context';
import { keys, useApiKeys } from '../api/queries';
import type { ApiKey, ApiKeysOverview, McpInfo, NewApiKey } from '../api/types';
import { useAuth } from '../auth';
import { AgentSnippets, CONNECT_AGENT_ID, ConnectAgentCard, CopyButton, McpStatusNotice } from '../components/AgentConnect';
import { PageHeading } from '../components/Layout';
import { PermissionMatrix } from '../components/PermissionMatrix';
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
  Loading,
  Notice,
  rowClass,
  tableClass,
  tdClass,
  thClass,
  useErrorMessage,
} from '../components/ui';
import { formatDate, formatDateTime } from '../format';
import { useI18n } from '../i18n';

type Message = { tone: 'success' | 'error'; text: string } | null;

const FIELDS = ['name', 'scopes', 'expires_in_days', 'allowed_ips', 'rate_limit', 'bans_per_hour'] as const;

type Field = (typeof FIELDS)[number];

type Errors = Partial<Record<Field, string>>;

/** The messages of a 422 by field; "allowed_ips.3" counts as allowed_ips. */
function errorsOf(failure: unknown): Errors | null {
  if (!(failure instanceof ApiError) || failure.status !== 422) {
    return null;
  }

  const errors: Errors = {};

  for (const field of FIELDS) {
    const messages = Object.entries(failure.errors)
      .filter(([key]) => key === field || key.startsWith(`${field}.`))
      .flatMap(([, list]) => list);

    if (messages.length > 0) {
      errors[field] = messages.join(' ');
    }
  }

  return errors;
}

/** The lengths offered: the usual ones up to the most allowed, and the default. */
function lengths(limits: ApiKeysOverview['limits']): number[] {
  return [...new Set([30, 90, 180, 365, limits.default_days])].filter((days) => days <= limits.max_days).sort((a, b) => a - b);
}

function KeyForm({ overview, onCreated, onCancel }: { overview: ApiKeysOverview; onCreated: (created: NewApiKey) => void; onCancel: () => void }) {
  const { t } = useI18n();
  const api = useApi();
  const queries = useQueryClient();
  const errorMessage = useErrorMessage();
  const id = useId();
  const [name, setName] = useState('');
  const [expiry, setExpiry] = useState(String(overview.limits.default_days));
  const [addresses, setAddresses] = useState('');
  const [rate, setRate] = useState('');
  const [bans, setBans] = useState('');
  // An agent's writes wait for a person unless this is unticked.
  const [approval, setApproval] = useState(true);
  // Read only unless more are ticked.
  const [scopes, setScopes] = useState<string[]>(overview.matrix.filter((row) => row.actions.includes('view')).map((row) => `${row.resource}:view`));
  const [errors, setErrors] = useState<Errors>({});
  const [failure, setFailure] = useState<string | null>(null);
  const [pending, setPending] = useState(false);

  const submit = (event: SyntheticEvent) => {
    event.preventDefault();
    setPending(true);
    setErrors({});
    setFailure(null);

    api
      .createApiKey({
        name,
        scopes,
        expires_in_days: expiry === 'never' ? null : Number(expiry),
        never_expires: expiry === 'never',
        allowed_ips: addresses.split(/[\s,]+/).filter((entry) => entry !== ''),
        rate_limit: rate.trim() === '' ? null : Number(rate),
        requires_approval: approval,
        bans_per_hour: bans.trim() === '' ? null : Number(bans),
      })
      .then(async (created) => {
        await queries.invalidateQueries({ queryKey: keys.apiKeys });
        onCreated(created);
      })
      .catch((error: unknown) => {
        setPending(false);
        const fields = errorsOf(error);

        if (fields === null) {
          setFailure(errorMessage(error));
        } else {
          setErrors(fields);
        }
      });
  };

  const described = (field: Field, hint: boolean) =>
    [hint ? `${id}-${field}-hint` : '', errors[field] === undefined ? '' : `${id}-${field}-error`].join(' ').trim() || undefined;

  const error = (field: Field) =>
    errors[field] !== undefined && (
      <p id={`${id}-${field}-error`} className={errorClass}>
        {errors[field]}
      </p>
    );

  return (
    <Card title={t('apiKeys.add')} intro={t('apiKeys.formIntro')}>
      <form onSubmit={submit} noValidate className="grid gap-5">
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          <div>
            <label htmlFor={`${id}-name`} className={labelClass}>
              {t('apiKeys.name')}
            </label>
            <input
              id={`${id}-name`}
              className={inputClass}
              value={name}
              maxLength={100}
              autoComplete="off"
              aria-invalid={errors.name !== undefined}
              aria-describedby={described('name', true)}
              onChange={(event) => {
                setName(event.target.value);
              }}
            />
            <p id={`${id}-name-hint`} className={hintClass}>
              {t('apiKeys.nameHint')}
            </p>
            {error('name')}
          </div>
          <div>
            <label htmlFor={`${id}-expiry`} className={labelClass}>
              {t('apiKeys.expiry')}
            </label>
            <select
              id={`${id}-expiry`}
              className={inputClass}
              value={expiry}
              aria-invalid={errors.expires_in_days !== undefined}
              aria-describedby={described('expires_in_days', false)}
              onChange={(event) => {
                setExpiry(event.target.value);
              }}
            >
              {lengths(overview.limits).map((days) => (
                <option key={days} value={String(days)}>
                  {t('apiKeys.days', { days })}
                </option>
              ))}
              {overview.limits.never && <option value="never">{t('apiKeys.never')}</option>}
            </select>
            {error('expires_in_days')}
          </div>
          <div>
            <label htmlFor={`${id}-rate`} className={labelClass}>
              {t('apiKeys.rateLimit')}
            </label>
            <input
              id={`${id}-rate`}
              type="number"
              min={1}
              max={overview.limits.max_rate_limit}
              className={inputClass}
              value={rate}
              placeholder={String(overview.limits.default_rate_limit)}
              aria-invalid={errors.rate_limit !== undefined}
              aria-describedby={described('rate_limit', true)}
              onChange={(event) => {
                setRate(event.target.value);
              }}
            />
            <p id={`${id}-rate_limit-hint`} className={hintClass}>
              {t('apiKeys.rateLimitHint', { count: overview.limits.default_rate_limit })}
            </p>
            {error('rate_limit')}
          </div>
          <div>
            <label htmlFor={`${id}-bans`} className={labelClass}>
              {t('apiKeys.bansPerHour')}
            </label>
            <input
              id={`${id}-bans`}
              type="number"
              min={0}
              max={overview.limits.max_bans_per_hour}
              className={inputClass}
              value={bans}
              placeholder={String(overview.limits.default_bans_per_hour)}
              aria-invalid={errors.bans_per_hour !== undefined}
              aria-describedby={described('bans_per_hour', true)}
              onChange={(event) => {
                setBans(event.target.value);
              }}
            />
            <p id={`${id}-bans_per_hour-hint`} className={hintClass}>
              {t('apiKeys.bansPerHourHint', { count: overview.limits.default_bans_per_hour })}
            </p>
            {error('bans_per_hour')}
          </div>
        </div>
        <div className="flex items-start gap-3">
          <input
            id={`${id}-approval`}
            type="checkbox"
            className="mt-0.5 size-4 shrink-0 accent-accent"
            checked={approval}
            aria-describedby={`${id}-approval-hint`}
            onChange={(event) => {
              setApproval(event.target.checked);
            }}
          />
          <div>
            <label htmlFor={`${id}-approval`} className="text-sm font-semibold text-ink">
              {t('apiKeys.requiresApproval')}
            </label>
            <p id={`${id}-approval-hint`} className="text-xs text-muted">
              {t('apiKeys.requiresApprovalHint')}
            </p>
          </div>
        </div>
        <div>
          <label htmlFor={`${id}-ips`} className={labelClass}>
            {t('apiKeys.allowedIps')}
          </label>
          <textarea
            id={`${id}-ips`}
            rows={2}
            className={`${inputClass} font-mono`}
            value={addresses}
            spellCheck={false}
            placeholder="203.0.113.10, 10.0.0.0/8"
            aria-invalid={errors.allowed_ips !== undefined}
            aria-describedby={described('allowed_ips', true)}
            onChange={(event) => {
              setAddresses(event.target.value);
            }}
          />
          <p id={`${id}-allowed_ips-hint`} className={hintClass}>
            {t('apiKeys.allowedIpsHint', { count: overview.limits.max_allowed_ips })}
          </p>
          {error('allowed_ips')}
        </div>
        <div className="grid gap-2">
          <p className="text-sm font-semibold text-ink">{t('apiKeys.scopes')}</p>
          <p className="text-sm text-muted">{t('apiKeys.scopesIntro')}</p>
          <PermissionMatrix matrix={overview.matrix} value={scopes} owner={false} onChange={setScopes} />
          {error('scopes')}
        </div>
        {failure !== null && <Notice tone="error">{failure}</Notice>}
        <div className="flex gap-2">
          <Button type="submit" variant="primary" disabled={pending}>
            {t('apiKeys.create')}
          </Button>
          <Button onClick={onCancel}>{t('common.cancel')}</Button>
        </div>
      </form>
    </Card>
  );
}

/**
 * The new key's token, shown this once: the server keeps only its hash.
 * The client setups for an agent come with it filled in, so they can be
 * copied as they are; once this card is closed, the token is gone.
 */
function NewKeyCard({ created, mcp, onDone }: { created: NewApiKey; mcp: McpInfo; onDone: () => void }) {
  const { t } = useI18n();
  const id = useId();

  return (
    <Card title={t('apiKeys.createdTitle', { name: created.data.name })} intro={t('apiKeys.createdIntro')}>
      <div className="grid gap-6">
        <div>
          <label htmlFor={`${id}-token`} className={labelClass}>
            {t('apiKeys.token')}
          </label>
          <div className="flex flex-wrap items-start gap-2">
            <input
              id={`${id}-token`}
              readOnly
              className={`${inputClass} flex-1 font-mono`}
              value={created.token}
              spellCheck={false}
              onFocus={(event) => {
                event.target.select();
              }}
            />
            <CopyButton primary text={created.token} failed={t('apiKeys.copyFailed')} />
          </div>
        </div>
        <div className="grid gap-3">
          <h3 className="text-sm font-semibold text-ink">{t('mcp.withThisKey')}</h3>
          <p className="text-sm text-muted">{t('mcp.withThisKeyIntro')}</p>
          {mcp.status !== 'available' && <McpStatusNotice mcp={mcp} />}
          <AgentSnippets mcp={mcp} apiKey={created.token} />
        </div>
        <Button className="justify-self-start" onClick={onDone}>
          {t('apiKeys.done')}
        </Button>
      </div>
    </Card>
  );
}

function Revoke({ apiKey, onMessage }: { apiKey: ApiKey; onMessage: (message: Message) => void }) {
  const { t } = useI18n();
  const api = useApi();
  const queries = useQueryClient();
  const errorMessage = useErrorMessage();
  const [confirming, setConfirming] = useState(false);
  const [pending, setPending] = useState(false);

  if (!confirming) {
    return (
      <Button
        small
        variant="danger"
        aria-label={`${t('apiKeys.revoke')} ${apiKey.name}`}
        onClick={() => {
          setConfirming(true);
        }}
      >
        {t('apiKeys.revoke')}
      </Button>
    );
  }

  return (
    <Confirm
      label={t('apiKeys.revoke')}
      pending={pending}
      onConfirm={() => {
        setPending(true);
        api
          .revokeApiKey(apiKey.id)
          .then(() => {
            onMessage({ tone: 'success', text: t('apiKeys.revoked', { name: apiKey.name }) });
          })
          .catch((failure: unknown) => {
            onMessage({ tone: 'error', text: errorMessage(failure) });
          })
          .finally(() => {
            void queries.invalidateQueries({ queryKey: keys.apiKeys });
          });
      }}
      onCancel={() => {
        setConfirming(false);
      }}
    >
      {t('apiKeys.revokeConfirm', { name: apiKey.name })}
    </Confirm>
  );
}

/**
 * The keys of the REST API and the MCP server: make one with scopes out of the person's own
 * permissions (read only unless more are ticked), see its token once,
 * see when each key was last used, and revoke any at once. Below the
 * keys, how to connect an AI agent to the MCP server.
 */
export function ApiKeysPage() {
  const { t, tag } = useI18n();
  const { can } = useAuth();
  const overview = useApiKeys();
  const [adding, setAdding] = useState(false);
  const [created, setCreated] = useState<NewApiKey | null>(null);
  const [message, setMessage] = useState<Message>(null);

  return (
    <>
      <PageHeading
        title={t('apiKeys.title')}
        intro={t('apiKeys.intro')}
        aside={
          overview.data !== undefined && (
            <div className="flex flex-wrap gap-2">
              <a
                href={`#${CONNECT_AGENT_ID}`}
                className="inline-flex min-h-10 items-center justify-center gap-2 rounded-lg border border-field/70 bg-surface px-4 py-2 text-sm font-semibold whitespace-nowrap text-ink transition hover:bg-hover"
              >
                {t('mcp.connect')}
              </a>
              {!adding && created === null && can('api_keys:create') && (
                <Button
                  variant="primary"
                  onClick={() => {
                    setAdding(true);
                    setMessage(null);
                  }}
                >
                  <Glyph name="plus" className="size-4" />
                  {t('apiKeys.add')}
                </Button>
              )}
            </div>
          )
        }
      />
      <div className="grid gap-6">
        {message !== null && <Notice tone={message.tone}>{message.text}</Notice>}
        {overview.isPending && <Loading />}
        {overview.isError && (
          <ErrorNotice
            error={overview.error}
            onRetry={() => {
              void overview.refetch();
            }}
          />
        )}
        {overview.data !== undefined && (
          <>
            {created !== null && (
              <NewKeyCard
                created={created}
                mcp={overview.data.mcp}
                onDone={() => {
                  setCreated(null);
                }}
              />
            )}
            {adding && (
              <KeyForm
                overview={overview.data}
                onCreated={(key) => {
                  setAdding(false);
                  setCreated(key);
                }}
                onCancel={() => {
                  setAdding(false);
                }}
              />
            )}
            <Card flush title={t('apiKeys.caption')} action={<Badge tone="info">{t('common.total', { count: overview.data.data.length })}</Badge>}>
              {overview.data.data.length === 0 ? (
                <div className="px-5 pb-6 sm:px-6">
                  <Empty icon="key">{t('apiKeys.empty')}</Empty>
                </div>
              ) : (
                <div className="overflow-x-auto">
                  <table className={tableClass}>
                    <caption className="sr-only">{t('apiKeys.caption')}</caption>
                    <thead>
                      <tr>
                        <th scope="col" className={thClass}>
                          {t('apiKeys.name')}
                        </th>
                        <th scope="col" className={thClass}>
                          {t('apiKeys.colAccount')}
                        </th>
                        <th scope="col" className={thClass}>
                          {t('apiKeys.scopes')}
                        </th>
                        <th scope="col" className={thClass}>
                          {t('apiKeys.colExpires')}
                        </th>
                        <th scope="col" className={thClass}>
                          {t('apiKeys.colLastUsed')}
                        </th>
                        {can('api_keys:delete') && (
                          <th scope="col" className={thClass}>
                            {t('rules.colActions')}
                          </th>
                        )}
                      </tr>
                    </thead>
                    <tbody>
                      {overview.data.data.map((apiKey) => (
                        <tr key={apiKey.id} className={rowClass}>
                          <th scope="row" className={`${tdClass} font-medium`}>
                            <span className="block">{apiKey.name}</span>
                            <span className="block font-mono text-xs text-muted">{apiKey.prefix}…</span>
                          </th>
                          <td className={tdClass}>
                            {apiKey.account === null ? <Badge tone="bad">{t('apiKeys.accountGone')}</Badge> : `@${apiKey.account.username}`}
                          </td>
                          <td className={`${tdClass} text-xs`}>
                            <span className="font-mono">{apiKey.scopes.join(', ')}</span>
                            {apiKey.account !== null && !apiKey.expired && apiKey.permissions.length < apiKey.scopes.length && (
                              <span className="mt-1 block text-muted">
                                {apiKey.permissions.length === 0 ? t('apiKeys.cutToNothing') : t('apiKeys.cutTo', { list: apiKey.permissions.join(', ') })}
                              </span>
                            )}
                            {apiKey.requires_approval && (
                              <span className="mt-1 block">
                                <Badge tone="info">{t('apiKeys.needsApproval')}</Badge>
                              </span>
                            )}
                            {apiKey.bans_per_hour !== null && <span className="mt-1 block text-muted">{t('apiKeys.bansLimit', { count: apiKey.bans_per_hour })}</span>}
                            {apiKey.allowed_ips.length > 0 && (
                              <span className="mt-1 block text-muted">{t('apiKeys.onlyFrom', { list: apiKey.allowed_ips.join(', ') })}</span>
                            )}
                          </td>
                          <td className={`${tdClass} whitespace-nowrap`}>
                            {apiKey.expired ? (
                              <Badge tone="bad">{t('apiKeys.expired')}</Badge>
                            ) : apiKey.expires_at === null ? (
                              <Badge tone="warn">{t('apiKeys.never')}</Badge>
                            ) : (
                              formatDate(apiKey.expires_at, tag)
                            )}
                          </td>
                          <td className={`${tdClass} text-muted`}>
                            {apiKey.last_used_at === null ? (
                              t('common.never')
                            ) : (
                              <>
                                <span className="block whitespace-nowrap">{formatDateTime(apiKey.last_used_at, tag)}</span>
                                <span className="block font-mono text-xs">{apiKey.last_used_ip}</span>
                              </>
                            )}
                          </td>
                          {can('api_keys:delete') && (
                            <td className={tdClass}>
                              <Revoke apiKey={apiKey} onMessage={setMessage} />
                            </td>
                          )}
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </Card>
            <ConnectAgentCard mcp={overview.data.mcp} />
          </>
        )}
      </div>
    </>
  );
}
