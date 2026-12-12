import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState, type SyntheticEvent } from 'react';
import { ApiError } from '../api/client';
import { useApi } from '../api/context';
import { keys, useSettings } from '../api/queries';
import type { Setting, SettingValue } from '../api/types';
import { useCan } from '../auth';
import { PageHeading } from '../components/Layout';
import { LogoSettings } from '../components/LogoSettings';
import { changedValues, SettingField, withDraft, type Raw } from '../components/SettingField';
import { Button, Card, ErrorNotice, Loading, Notice, useErrorMessage } from '../components/ui';
import { useI18n } from '../i18n';

/**
 * A group of four or more numbers, such as the request limits, gets a
 * whole row, its fields side by side.
 */
function wide(list: Setting[]): boolean {
  return list.length >= 4 && list.every((setting) => setting.type === 'int' || setting.type === 'nullable_int');
}

function groupOf(key: string): string {
  return key.split('.').slice(0, -1).join('.');
}

/**
 * The edge firewalls have a page of their own, and a stage's options are
 * on its card of the Components page.
 */
function onThisPage(setting: Setting): boolean {
  return !setting.key.startsWith('edge.') && (setting.stage ?? null) === null;
}

export function SettingsPage() {
  const i18n = useI18n();
  const { t } = i18n;
  const api = useApi();
  const queries = useQueryClient();
  const errorMessage = useErrorMessage();
  const settings = useSettings();
  const canSave = useCan()('settings:update');
  const [drafts, setDrafts] = useState<Record<string, Raw>>({});
  const [forget, setForget] = useState<string[]>([]);
  const [invalid, setInvalid] = useState<ApiError | null>(null);
  const [message, setMessage] = useState<{ tone: 'success' | 'error'; text: string } | null>(null);

  const all = (settings.data?.settings ?? []).filter(onThisPage);

  const save = useMutation({
    mutationFn: (change: { values: Record<string, SettingValue>; forget: string[] }) =>
      api.updateSettings(change.values, change.forget),
    onSuccess: async (result) => {
      queries.setQueryData(keys.settings, result);
      await queries.invalidateQueries({ queryKey: keys.dashboard });
      setDrafts({});
      setForget([]);
      setInvalid(null);
      setMessage({ tone: 'success', text: t('settings.saved') });
    },
    onError: (error) => {
      if (error instanceof ApiError && error.status === 422) {
        setInvalid(error);
        setMessage({ tone: 'error', text: error.field('values') ?? t('settings.errors') });
      } else {
        setMessage({ tone: 'error', text: errorMessage(error) });
      }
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

  const groups = new Map<string, Setting[]>();

  for (const setting of all) {
    const group = groupOf(setting.key);
    groups.set(group, [...(groups.get(group) ?? []), setting]);
  }

  return (
    <>
      <PageHeading title={t('settings.title')} intro={t('settings.intro')} />
      {canSave ? <LogoSettings /> : <div className="mb-5"><Notice tone="success">{t('settings.readOnly')}</Notice></div>}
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
          <fieldset disabled={!canSave} className="grid min-w-0 gap-5 lg:grid-cols-2">
            {[...groups.entries()].map(([group, list]) => (
              <Card key={group} title={i18n.maybe(`group.${group}`) ?? group} className={wide(list) ? 'lg:col-span-2' : ''}>
                <div className={wide(list) ? 'grid gap-5 sm:grid-cols-2 xl:grid-cols-4' : 'grid gap-5'}>
                  {list.map((setting) => (
                    <SettingField
                      key={setting.key}
                      setting={setting}
                      raw={drafts[setting.key]}
                      forgotten={forget.includes(setting.key)}
                      error={invalid?.field(setting.key)}
                      onChange={(raw) => {
                        setDrafts(withDraft(drafts, setting.key, raw));
                      }}
                      onForget={(yes) => {
                        setForget(yes ? [...forget, setting.key] : forget.filter((key) => key !== setting.key));
                      }}
                    />
                  ))}
                </div>
              </Card>
            ))}
          </fieldset>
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
