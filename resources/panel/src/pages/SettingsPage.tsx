import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useId, useState, type SyntheticEvent } from 'react';
import { ApiError } from '../api/client';
import { useApi } from '../api/context';
import { keys, useSettings } from '../api/queries';
import type { Setting, SettingValue } from '../api/types';
import { PageHeading } from '../components/Layout';
import { LogoSettings } from '../components/LogoSettings';
import { Badge, Button, Card, errorClass, ErrorNotice, hintClass, inputClass, labelClass, Loading, Notice, useErrorMessage } from '../components/ui';
import { useI18n, type I18n } from '../i18n';

/** What an input holds: a checkbox's state, a text, or the boxes ticked. */
type Raw = boolean | string | string[];

function isList(setting: Setting): boolean {
  return setting.type === 'strings' || setting.type === 'ip_ranges';
}

function toRaw(setting: Setting, value: SettingValue): Raw {
  if (setting.type === 'bool') {
    return value === true;
  }

  if (isList(setting)) {
    const items = Array.isArray(value) ? value : [];
    return setting.choices.length > 0 ? items : items.join('\n');
  }

  return value === null || Array.isArray(value) ? '' : String(value);
}

function toValue(setting: Setting, raw: Raw): SettingValue {
  if (typeof raw === 'boolean' || Array.isArray(raw)) {
    return raw;
  }

  switch (setting.type) {
    case 'int':
    case 'nullable_int': {
      const text = raw.trim();

      if (text === '') {
        return setting.type === 'nullable_int' ? null : '';
      }

      return /^-?\d+$/.test(text) ? Number(text) : text;
    }
    case 'nullable_string':
      return raw.trim() === '' ? null : raw;
    case 'strings':
    case 'ip_ranges':
      return raw
        .split('\n')
        .map((line) => line.trim())
        .filter((line) => line !== '');
    default:
      return raw;
  }
}

function same(a: SettingValue, b: SettingValue): boolean {
  return JSON.stringify(a) === JSON.stringify(b);
}

function describe(setting: Setting, value: SettingValue, i18n: I18n): string {
  if (value === null) {
    return i18n.t('settings.off');
  }

  if (typeof value === 'boolean') {
    return i18n.t(value ? 'dashboard.on' : 'dashboard.off');
  }

  if (Array.isArray(value)) {
    if (value.length === 0) {
      return i18n.t('settings.empty');
    }

    return value.map((item) => (setting.choices.length > 0 ? (i18n.maybe(`choice.${item}`) ?? item) : item)).join(', ');
  }

  return String(value);
}

/**
 * A group of four or more numbers, such as the request limits, gets a
 * whole row, its fields side by side.
 */
function wide(list: Setting[]): boolean {
  return list.length >= 4 && list.every((setting) => setting.type === 'int' || setting.type === 'nullable_int');
}

/** A checkbox drawn as an on/off switch; it stays a checkbox for assistive technology. */
const switchClass =
  "relative h-5 w-9 shrink-0 cursor-pointer appearance-none rounded-full bg-field transition-colors after:absolute after:top-0.5 after:left-0.5 after:size-4 after:rounded-full after:bg-white after:shadow-sm after:transition-[left] after:content-[''] checked:bg-brand-from checked:after:left-[1.125rem] disabled:cursor-not-allowed disabled:opacity-50";

function groupOf(key: string): string {
  return key.split('.').slice(0, -1).join('.');
}

function SettingField({
  setting,
  raw,
  forgotten,
  error,
  onChange,
  onForget,
}: {
  setting: Setting;
  raw: Raw;
  forgotten: boolean;
  error: string | undefined;
  onChange: (raw: Raw) => void;
  onForget: (forget: boolean) => void;
}) {
  const i18n = useI18n();
  const { t } = i18n;
  const id = useId();
  const label = i18n.maybe(`setting.${setting.key}`) ?? setting.key;
  const shown = forgotten ? toRaw(setting, setting.default) : raw;
  const hints: string[] = [t('settings.default', { value: describe(setting, setting.default, i18n) })];

  if (isList(setting) && setting.choices.length === 0) hints.push(t('settings.lines'));
  if (setting.type === 'nullable_int' || setting.type === 'nullable_string') hints.push(t('settings.nullable'));
  if (setting.min !== null && setting.max !== null) hints.push(t('settings.range', { min: setting.min, max: setting.max }));
  else if (setting.min !== null) hints.push(t('settings.min', { min: setting.min }));

  const describedBy = `${id}-hint${error === undefined ? '' : ` ${id}-error`}`;
  const common = {
    disabled: forgotten,
    'aria-invalid': error !== undefined,
    'aria-describedby': describedBy,
  };

  let input;

  if (setting.type === 'bool') {
    input = (
      <div className="flex items-center gap-3">
        <input
          id={id}
          type="checkbox"
          className={switchClass}
          checked={shown === true}
          {...common}
          onChange={(event) => {
            onChange(event.target.checked);
          }}
        />
        <label htmlFor={id} className="text-sm font-semibold text-ink">
          {label}
        </label>
      </div>
    );
  } else if (isList(setting) && setting.choices.length > 0) {
    // toRaw gives a list with choices as an array, and its boxes keep it one.
    const ticked = shown as string[];

    input = (
      <fieldset aria-describedby={describedBy}>
        <legend className={labelClass}>{label}</legend>
        {setting.choices.map((choice) => (
          <label key={choice} className="mt-2 flex items-center gap-2.5 text-sm text-ink first-of-type:mt-0">
            <input
              type="checkbox"
              className="size-4 shrink-0 rounded accent-brand-from"
              checked={ticked.includes(choice)}
              disabled={forgotten}
              onChange={(event) => {
                onChange(event.target.checked ? [...ticked, choice] : ticked.filter((item) => item !== choice));
              }}
            />
            {i18n.maybe(`choice.${choice}`) ?? choice}
          </label>
        ))}
      </fieldset>
    );
  } else {
    // Any other setting is text in toRaw and in its input.
    const text = shown as string;

    input = (
      <>
        <label htmlFor={id} className={labelClass}>
          {label}
        </label>
        {isList(setting) ? (
          <textarea
            id={id}
            rows={Math.min(8, Math.max(3, text.split('\n').length + 1))}
            className={`${inputClass} font-mono leading-relaxed`}
            spellCheck={false}
            value={text}
            {...common}
            onChange={(event) => {
              onChange(event.target.value);
            }}
          />
        ) : (
          <input
            id={id}
            type={setting.type === 'int' || setting.type === 'nullable_int' ? 'number' : 'text'}
            min={setting.min ?? undefined}
            max={setting.max ?? undefined}
            list={setting.suggestions.length > 0 ? `${id}-suggestions` : undefined}
            className={inputClass}
            value={text}
            {...common}
            onChange={(event) => {
              onChange(event.target.value);
            }}
          />
        )}
        {setting.suggestions.length > 0 && (
          <datalist id={`${id}-suggestions`}>
            {setting.suggestions.map((suggestion) => (
              <option key={suggestion} value={suggestion} />
            ))}
          </datalist>
        )}
      </>
    );
  }

  return (
    <div className="min-w-0">
      {input}
      <p id={`${id}-hint`} className={hintClass}>
        {hints.join(' · ')}
      </p>
      {error !== undefined && (
        <p id={`${id}-error`} className={errorClass}>
          {error}
        </p>
      )}
      <div className="mt-2 flex flex-wrap items-center gap-2 empty:hidden">
        {setting.stored && !forgotten && <Badge tone="info">{t('settings.stored')}</Badge>}
        {forgotten && <Badge tone="warn">{t('settings.willReset')}</Badge>}
        {setting.stored && (
          <Button
            small
            onClick={() => {
              onForget(!forgotten);
            }}
          >
            {forgotten ? t('settings.keep') : t('settings.useConfig')}
          </Button>
        )}
      </div>
    </div>
  );
}

export function SettingsPage() {
  const i18n = useI18n();
  const { t } = i18n;
  const api = useApi();
  const queries = useQueryClient();
  const errorMessage = useErrorMessage();
  const settings = useSettings();
  const [drafts, setDrafts] = useState<Record<string, Raw>>({});
  const [forget, setForget] = useState<string[]>([]);
  const [invalid, setInvalid] = useState<ApiError | null>(null);
  const [message, setMessage] = useState<{ tone: 'success' | 'error'; text: string } | null>(null);

  const all = settings.data?.settings ?? [];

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

    const values: Record<string, SettingValue> = {};

    for (const setting of all) {
      const raw = drafts[setting.key];

      if (raw === undefined || forget.includes(setting.key)) {
        continue;
      }

      const value = toValue(setting, raw);

      if (!same(value, setting.value)) {
        values[setting.key] = value;
      }
    }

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
      <LogoSettings />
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
            {[...groups.entries()].map(([group, list]) => (
              <Card key={group} title={i18n.maybe(`group.${group}`) ?? group} className={wide(list) ? 'lg:col-span-2' : ''}>
                <div className={wide(list) ? 'grid gap-5 sm:grid-cols-2 xl:grid-cols-4' : 'grid gap-5'}>
                  {list.map((setting) => (
                    <SettingField
                      key={setting.key}
                      setting={setting}
                      raw={drafts[setting.key] ?? toRaw(setting, setting.value)}
                      forgotten={forget.includes(setting.key)}
                      error={invalid?.field(setting.key)}
                      onChange={(raw) => {
                        setDrafts({ ...drafts, [setting.key]: raw });
                      }}
                      onForget={(yes) => {
                        setForget(yes ? [...forget, setting.key] : forget.filter((key) => key !== setting.key));
                      }}
                    />
                  ))}
                </div>
              </Card>
            ))}
          </div>
          <div className="sticky bottom-4 z-10 mt-6 flex justify-end rounded-2xl border border-line bg-surface/95 px-4 py-3 shadow-card backdrop-blur">
            <Button type="submit" variant="primary" disabled={save.isPending}>
              {t('settings.save')}
            </Button>
          </div>
        </form>
      )}
    </>
  );
}
