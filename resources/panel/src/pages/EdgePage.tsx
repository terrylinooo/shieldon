import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useId, useState, type SyntheticEvent } from 'react';
import { Navigate, NavLink, useParams } from 'react-router';
import { ApiError } from '../api/client';
import { useApi } from '../api/context';
import { useCan } from '../auth';
import { keys, useEdge, useSettings } from '../api/queries';
import type { EdgeTestResult, Setting, SettingValue } from '../api/types';
import { EdgeCard, PROVIDER_TITLES, providerTitle } from '../components/Edge';
import { EdgeRangesCard } from '../components/EdgeRanges';
import { PageHeading } from '../components/Layout';
import { changedValues, SettingField, SourceActions, switchClass, withDraft, type Raw } from '../components/SettingField';
import { Button, Card, ErrorNotice, Loading, Notice, useErrorMessage } from '../components/ui';
import { formatNumber } from '../format';
import { useI18n } from '../i18n';

/** docs/3.x/edge-firewalls.md, where each provider's setup and its minimal permissions are described. */
export const EDGE_DOCS = 'https://github.com/terrylinooo/shieldon/blob/3.x/docs/3.x/edge-firewalls.md';

const DRIVERS = 'edge.drivers';

/** The options that apply to every provider, in the order shown. */
const GENERAL = ['edge.dry_run', 'edge.sync_on_change', 'edge.skip_trusted_bots', 'edge.max_entries', 'edge.never_block'];

/** Each provider: its name, the section of edge-firewalls.md on its setup, and its fields in the order shown. */
const PROVIDERS = [
  { name: 'cloudflare', title: PROVIDER_TITLES.cloudflare, anchor: 'cloudflare', fields: ['api_token', 'account_id', 'list_id'] },
  {
    name: 'aws',
    title: PROVIDER_TITLES.aws,
    anchor: 'aws-waf',
    fields: [
      'access_key_id',
      'secret_access_key',
      'session_token',
      'region',
      'scope',
      'ipv4_set_name',
      'ipv4_set_id',
      'ipv6_set_name',
      'ipv6_set_id',
    ],
  },
  {
    name: 'google',
    title: PROVIDER_TITLES.google,
    anchor: 'google-cloud-armor',
    fields: ['credentials', 'project_id', 'location', 'ipv4_group', 'ipv6_group'],
  },
  {
    name: 'azure',
    title: PROVIDER_TITLES.azure,
    anchor: 'azure-waf',
    fields: [
      'tenant_id',
      'client_id',
      'client_secret',
      'subscription_id',
      'resource_group',
      'policy_name',
      'policy_type',
      'match_variable',
      'ipv6',
    ],
  },
] as const;

type Provider = (typeof PROVIDERS)[number];

const tabClass = ({ isActive }: { isActive: boolean }) =>
  `-mb-px inline-flex shrink-0 items-center gap-2 whitespace-nowrap border-b-2 px-4 py-2.5 text-sm font-semibold transition-colors ${
    isActive ? 'border-accent text-accent-ink' : 'border-transparent text-muted hover:border-line hover:text-ink'
  }`;

/** The values a field takes, offered as suggestions; the server takes them in any case. */
const SUGGESTIONS: Record<string, string[]> = {
  'edge.providers.aws.scope': ['REGIONAL', 'CLOUDFRONT'],
  'edge.providers.google.location': ['global'],
  'edge.providers.azure.policy_type': ['front_door', 'application_gateway'],
  'edge.providers.azure.match_variable': ['SocketAddr', 'RemoteAddr'],
};

/** "gcp" is listed for "google", as the server reads it. */
function driverName(name: string): string {
  return name === 'gcp' ? 'google' : name;
}

function TestConnection({ provider }: { provider: Provider }) {
  const { t, tag } = useI18n();
  const api = useApi();
  const errorMessage = useErrorMessage();
  const [result, setResult] = useState<EdgeTestResult | null>(null);
  const test = useMutation({
    mutationFn: () => api.testEdge(provider.name),
    onMutate: () => {
      setResult(null);
    },
    onSuccess: setResult,
    onError: (error) => {
      setResult({ ok: false, provider: provider.title, message: errorMessage(error) });
    },
  });

  return (
    <div className="mt-5 flex flex-wrap items-center gap-3 border-t border-line pt-4">
      <Button
        small
        disabled={test.isPending}
        onClick={() => {
          test.mutate();
        }}
      >
        {test.isPending ? t('edgePage.testing') : t('edgePage.test')}
      </Button>
      <p className="min-w-0 flex-1 text-xs text-muted" aria-live="polite">
        {result === null ? (
          t('edgePage.testNote')
        ) : result.ok ? (
          <span className="font-medium text-good">
            {t('edgePage.testOk', { provider: result.provider, count: formatNumber(result.held, tag) })}
          </span>
        ) : (
          <span className="font-medium text-bad">{t('edgePage.testFailed', { message: result.message })}</span>
        )}
      </p>
    </div>
  );
}

/**
 * The edge firewalls, in tabs: the first (/edge) has the sync status, the
 * ranges of the edge networks and the options for every provider; each
 * provider has its own (/edge/cloudflare...). The tabs share one form, so
 * a change on one is kept while another is open and saved with the rest.
 */
export function EdgePage() {
  const { tab } = useParams();
  const current = PROVIDERS.find((provider) => provider.name === tab);

  return tab !== undefined && current === undefined ? <Navigate to="/edge" replace /> : <EdgeTabs provider={current} />;
}

function EdgeTabs({ provider: current }: { provider: Provider | undefined }) {
  const i18n = useI18n();
  const { t } = i18n;
  const can = useCan();
  const canSave = can('settings:update');
  const api = useApi();
  const queries = useQueryClient();
  const errorMessage = useErrorMessage();
  const switchId = useId();
  const settings = useSettings();
  const edge = useEdge();
  const [drafts, setDrafts] = useState<Record<string, Raw>>({});
  const [forget, setForget] = useState<string[]>([]);
  const [invalid, setInvalid] = useState<ApiError | null>(null);
  const [message, setMessage] = useState<{ tone: 'success' | 'error'; text: string } | null>(null);
  const [syncMessage, setSyncMessage] = useState<{ tone: 'success' | 'error'; text: string } | null>(null);

  const all = (settings.data?.settings ?? []).filter((setting) => setting.key.startsWith('edge.'));
  const byKey = new Map(all.map((setting) => [setting.key, setting]));
  const drivers = byKey.get(DRIVERS);
  const driversForgotten = forget.includes(DRIVERS);
  const switchedOn = (
    driversForgotten ? (drivers?.default as string[] | null) : ((drafts[DRIVERS] as string[] | undefined) ?? (drivers?.value as string[] | null))
  )?.map(driverName) ?? [];

  const save = useMutation({
    mutationFn: (change: { values: Record<string, SettingValue>; forget: string[] }) => api.updateSettings(change.values, change.forget),
    onSuccess: async (result) => {
      queries.setQueryData(keys.settings, result);
      await queries.invalidateQueries({ queryKey: keys.edge });
      setDrafts({});
      setForget([]);
      setInvalid(null);
      setMessage({ tone: 'success', text: t('settings.saved') });
    },
    onError: (error) => {
      if (error instanceof ApiError && error.status === 422) {
        setInvalid(error);
        setMessage({ tone: 'error', text: error.field('values') ?? error.field(DRIVERS) ?? t('settings.errors') });
      } else {
        setMessage({ tone: 'error', text: errorMessage(error) });
      }
    },
  });

  const sync = useMutation({
    mutationFn: () => api.syncEdge(),
    onMutate: () => {
      setSyncMessage(null);
    },
    onSuccess: async (result) => {
      setSyncMessage({
        tone: 'success',
        text: result.queued ? t(result.dry_run ? 'edgePage.syncDryRun' : 'edgePage.syncQueued') : t('edgePage.syncAlready'),
      });
      await queries.invalidateQueries({ queryKey: keys.edge });
    },
    onError: (error) => {
      setSyncMessage({ tone: 'error', text: error instanceof ApiError && error.status === 422 ? error.message : errorMessage(error) });
    },
  });

  const submit = (event: SyntheticEvent) => {
    event.preventDefault();

    const values = changedValues(all, drafts, forget);

    if (Object.keys(values).length === 0 && forget.length === 0) {
      setMessage({ tone: 'success', text: t('settings.nothing') });
      return;
    }

    setMessage(null);
    save.mutate({ values, forget });
  };

  const toggleForget = (key: string, yes: boolean) => {
    setForget(yes ? [...forget, key] : forget.filter((item) => item !== key));
  };

  const field = (key: string) => {
    const setting = byKey.get(key);

    if (setting === undefined) {
      return null;
    }

    const shown: Setting = key in SUGGESTIONS ? { ...setting, suggestions: SUGGESTIONS[key] as string[] } : setting;

    // Credentials need their own permission, on top of changing settings.
    const locked = !canSave || (setting.type === 'secret' && !can('edge_credentials:update'));

    return (
      <fieldset key={key} disabled={locked} className="min-w-0">
      <SettingField
        setting={shown}
        raw={drafts[key]}
        forgotten={forget.includes(key)}
        error={invalid?.field(key)}
        onChange={(raw) => {
          setDrafts(withDraft(drafts, key, raw));
        }}
        onForget={(yes) => {
          toggleForget(key, yes);
        }}
      />
      </fieldset>
    );
  };

  const proxy = edge.data?.trusted_proxy ?? null;

  return (
    <>
      <PageHeading
        title={t('edgePage.title')}
        intro={t('edgePage.intro')}
        aside={
          can('edge:sync') && (
            <Button
              variant="primary"
              disabled={sync.isPending}
              onClick={() => {
                sync.mutate();
              }}
            >
              {t('edgePage.sync')}
            </Button>
          )
        }
      />
      <div className="mb-5 empty:mb-0" aria-live="polite">
        {syncMessage !== null && <Notice tone={syncMessage.tone}>{syncMessage.text}</Notice>}
      </div>
      <nav aria-label={t('edgePage.tabs')} className="mb-6 flex gap-1 overflow-x-auto border-b border-line">
        <NavLink to="/edge" end className={tabClass}>
          {t('edgePage.tab.overview')}
        </NavLink>
        {PROVIDERS.map((provider) => (
          <NavLink key={provider.name} to={`/edge/${provider.name}`} className={tabClass}>
            {provider.title}
            {switchedOn.includes(provider.name) && (
              <span className="size-2 rounded-full bg-good" title={t('dashboard.on')}>
                <span className="sr-only">{t('edgePage.tabOn')}</span>
              </span>
            )}
          </NavLink>
        ))}
      </nav>
      {current === undefined && (
        <>
          <EdgeCard className="mb-5" title={t('edgePage.status')} />
          <EdgeRangesCard className="mb-5" />
        </>
      )}
      {!canSave && (
        <div className="mb-5">
          <Notice tone="success">{t('settings.readOnly')}</Notice>
        </div>
      )}
      {settings.isPending && <Loading />}
      {settings.isError && (
        <ErrorNotice
          error={settings.error}
          onRetry={() => {
            void settings.refetch();
          }}
        />
      )}
      {settings.data !== undefined && (
        <form onSubmit={submit} noValidate>
          <div className="mb-5 empty:mb-0" aria-live="polite">
            {message !== null && <Notice tone={message.tone}>{message.text}</Notice>}
          </div>
          <div className="grid gap-5 lg:grid-cols-2">
            {current === undefined && (
              <Card title={t('edgePage.general')} intro={t('edgePage.generalIntro')} className="lg:col-span-2">
                <div className="grid gap-5 md:grid-cols-2">
                  <div className="grid content-start gap-5">{GENERAL.slice(0, 3).map(field)}</div>
                  <div className="grid content-start gap-5">{GENERAL.slice(3).map(field)}</div>
                </div>
                <div className="mt-5 grid gap-5 border-t border-line pt-5 md:grid-cols-2">
                  {drivers !== undefined && (
                    <div className="min-w-0">
                      <p className="text-sm font-semibold text-ink">{t('edgePage.drivers')}</p>
                      <p className="mt-1 text-sm text-ink">
                        {switchedOn.length === 0
                          ? t('edgePage.driversNone')
                          : switchedOn.map((name) => providerTitle(name)).join(', ')}
                      </p>
                      <p className="mt-1.5 text-xs text-muted">{t('edgePage.driversHint')}</p>
                      <fieldset disabled={!canSave}>
                        <SourceActions
                          stored={drivers.stored}
                          forgotten={driversForgotten}
                          onForget={(yes) => {
                            toggleForget(DRIVERS, yes);
                          }}
                        />
                      </fieldset>
                      {invalid?.field(DRIVERS) !== undefined && (
                        <p className="mt-1.5 text-sm font-medium text-bad">{invalid.field(DRIVERS)}</p>
                      )}
                    </div>
                  )}
                  <div className="min-w-0">
                    <p className="text-sm font-semibold text-ink">{t('edgePage.proxy')}</p>
                    <p className="mt-1 text-sm text-ink">
                      {proxy === null ? t('edgePage.proxyNone') : (i18n.maybe(`proxy.${proxy}`) ?? proxy)}
                    </p>
                    <p className="mt-1.5 text-xs text-muted">{t('edgePage.proxyHint')}</p>
                  </div>
                </div>
              </Card>
            )}
            {PROVIDERS.filter((provider) => provider === current).map((provider) => {
              const on = switchedOn.includes(provider.name);
              const problem = on ? edge.data?.problems[provider.name] : undefined;

              return (
                <Card
                  key={provider.name}
                  title={provider.title}
                  className="lg:col-span-2"
                  intro={
                    <a
                      href={`${EDGE_DOCS}#${provider.anchor}`}
                      target="_blank"
                      rel="noreferrer"
                      className="font-semibold text-accent hover:underline"
                    >
                      {t('edgePage.guide', { provider: provider.title })}
                    </a>
                  }
                  action={
                    <div className="flex items-center gap-2.5">
                      <input
                        id={`${switchId}-${provider.name}`}
                        type="checkbox"
                        className={switchClass}
                        checked={on}
                        aria-label={t('edgePage.switch', { provider: provider.title })}
                        disabled={drivers === undefined || driversForgotten || !canSave}
                        onChange={(event) => {
                          const next = event.target.checked
                            ? [...switchedOn, provider.name]
                            : switchedOn.filter((name) => name !== provider.name);
                          setDrafts(withDraft(drafts, DRIVERS, next));
                        }}
                      />
                      <label htmlFor={`${switchId}-${provider.name}`} aria-hidden="true" className="text-sm font-semibold text-ink">
                        {on ? t('dashboard.on') : t('dashboard.off')}
                      </label>
                    </div>
                  }
                >
                  {problem !== undefined && <p className="mb-4 text-sm font-medium text-bad">{problem}</p>}
                  <div className="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
                    {provider.fields.map((name) => field(`edge.providers.${provider.name}.${name}`))}
                  </div>
                  {can('edge:test') && <TestConnection provider={provider} />}
                </Card>
              );
            })}
          </div>
          {canSave && (
            <div className="sticky bottom-4 z-10 mt-6 flex justify-end rounded-2xl border border-line bg-surface/95 px-4 py-3 shadow-card backdrop-blur">
              <Button type="submit" variant="primary" disabled={save.isPending}>
                {t('settings.save')}
              </Button>
            </div>
          )}
        </form>
      )}
    </>
  );
}
