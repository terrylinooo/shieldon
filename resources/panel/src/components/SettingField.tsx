import { useId, useState } from 'react';
import type { Setting, SettingValue } from '../api/types';
import { useI18n, type I18n } from '../i18n';
import { Badge, Button, errorClass, hintClass, inputClass, labelClass } from './ui';

/**
 * What an input holds: a checkbox's state, a text, or the boxes ticked.
 * For a credential: the new value typed, or false to clear it.
 */
export type Raw = boolean | string | string[];

export function isList(setting: Setting): boolean {
  return setting.type === 'strings' || setting.type === 'ip_ranges' || setting.type === 'names';
}

export function toRaw(setting: Setting, value: SettingValue): Raw {
  if (setting.type === 'bool') {
    return value === true;
  }

  if (isList(setting)) {
    const items = Array.isArray(value) ? value : [];
    return setting.choices.length > 0 ? items : items.join('\n');
  }

  return value === null || Array.isArray(value) ? '' : String(value);
}

export function toValue(setting: Setting, raw: Raw): SettingValue {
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
    case 'names':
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

/**
 * The values to store: each draft that differs from the value in force.
 * A credential is never sent back, so its draft is the change itself: a
 * new value, or false to clear it; an empty one changes nothing.
 */
export function changedValues(settings: Setting[], drafts: Record<string, Raw>, forget: string[]): Record<string, SettingValue> {
  const values: Record<string, SettingValue> = {};

  for (const setting of settings) {
    const raw = drafts[setting.key];

    if (raw === undefined || forget.includes(setting.key)) {
      continue;
    }

    if (setting.type === 'secret') {
      if (raw === false || (typeof raw === 'string' && raw.trim() !== '')) {
        values[setting.key] = raw === false ? null : raw;
      }

      continue;
    }

    const value = toValue(setting, raw);

    if (!same(value, setting.value)) {
      values[setting.key] = value;
    }
  }

  return values;
}

/** The drafts with $raw for $key, or without a draft for it when $raw is undefined. */
export function withDraft(drafts: Record<string, Raw>, key: string, raw: Raw | undefined): Record<string, Raw> {
  const next = Object.entries(drafts).filter(([name]) => name !== key);

  return Object.fromEntries(raw === undefined ? next : [...next, [key, raw]]);
}

export function describe(setting: Setting, value: SettingValue, i18n: I18n): string {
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

  return setting.choices.length > 0 ? (i18n.maybe(`choice.${String(value)}`) ?? String(value)) : String(value);
}

/** A checkbox drawn as an on/off switch; it stays a checkbox for assistive technology. */
export const switchClass =
  "relative h-5 w-9 shrink-0 cursor-pointer appearance-none rounded-full bg-field transition-colors after:absolute after:top-0.5 after:start-0.5 after:size-4 after:rounded-full after:bg-white after:shadow-sm after:transition-[inset-inline-start] after:content-[''] checked:bg-brand-from checked:after:start-[1.125rem] disabled:cursor-not-allowed disabled:opacity-50";

/** Where the value in force comes from, and the way back to the configuration's. */
export function SourceActions({
  stored,
  forgotten,
  onForget,
}: {
  stored: boolean;
  forgotten: boolean;
  onForget: (forget: boolean) => void;
}) {
  const { t } = useI18n();

  return (
    <div className="mt-2 flex flex-wrap items-center gap-2 empty:hidden">
      {stored && !forgotten && <Badge tone="info">{t('settings.stored')}</Badge>}
      {forgotten && <Badge tone="warn">{t('settings.willReset')}</Badge>}
      {stored && (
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
  );
}

interface FieldProps {
  setting: Setting;
  /** The draft; undefined when the value in force is unchanged. */
  raw: Raw | undefined;
  forgotten: boolean;
  error: string | undefined;
  /** undefined drops the draft. */
  onChange: (raw: Raw | undefined) => void;
  onForget: (forget: boolean) => void;
}

/** Credentials that span lines, such as a JSON key, typed in a text area. */
const MULTILINE = new Set(['edge.providers.google.credentials']);

/**
 * A credential: never shown, only whether one is set and where it comes
 * from. "Replace" opens a write-only input, "Clear" stores none.
 */
function SecretField({ setting, raw, forgotten, error, onChange, onForget }: FieldProps) {
  const i18n = useI18n();
  const { t } = i18n;
  const id = useId();
  const [reading, setReading] = useState<string | null>(null);
  const label = i18n.maybe(`setting.${setting.key}`) ?? setting.key;
  const multiline = MULTILINE.has(setting.key);
  const set = forgotten ? setting.default_set === true : setting.set === true;
  const fromConfig = forgotten || !setting.stored;
  // A value read from .env is not stored here, so not encrypted by the panel.
  const shownFromConfig = set && fromConfig && raw === undefined;
  const hints = [i18n.maybe(`help.${setting.key}`), t(shownFromConfig ? 'secret.hintConfig' : 'secret.hint')].filter(
    (hint) => hint !== undefined,
  );
  const describedBy = `${id}-hint${error === undefined ? '' : ` ${id}-error`}`;

  return (
    <div className="min-w-0">
      <p id={`${id}-label`} className={labelClass}>
        {label}
      </p>
      <div className="flex flex-wrap items-center gap-2">
        {raw === false ? (
          <Badge tone="warn">{t('secret.willClear')}</Badge>
        ) : (
          <Badge tone={set ? 'good' : 'neutral'}>{set ? t('secret.set') : t('secret.unset')}</Badge>
        )}
        {shownFromConfig && <span className="text-xs text-muted">{t('secret.fromConfig')}</span>}
        {raw === undefined && !forgotten && (
          <>
            <Button
              small
              onClick={() => {
                onChange('');
              }}
            >
              {set ? t('secret.replace') : t('secret.enter')}
            </Button>
            {set && (
              <Button
                small
                onClick={() => {
                  onChange(false);
                }}
              >
                {t('secret.clear')}
              </Button>
            )}
          </>
        )}
        {raw === false && (
          <Button
            small
            onClick={() => {
              onChange(undefined);
            }}
          >
            {t('secret.undo')}
          </Button>
        )}
      </div>
      {typeof raw === 'string' && (
        <div className="mt-2 grid gap-2">
          <label htmlFor={id} className="sr-only">
            {t('secret.new', { name: label })}
          </label>
          {multiline ? (
            <textarea
              id={id}
              rows={5}
              className={`${inputClass} font-mono text-xs leading-relaxed`}
              spellCheck={false}
              autoComplete="off"
              value={raw}
              aria-invalid={error !== undefined}
              aria-describedby={describedBy}
              onChange={(event) => {
                onChange(event.target.value);
              }}
            />
          ) : (
            <input
              id={id}
              type="password"
              className={inputClass}
              autoComplete="new-password"
              spellCheck={false}
              value={raw}
              aria-invalid={error !== undefined}
              aria-describedby={describedBy}
              onChange={(event) => {
                onChange(event.target.value);
              }}
            />
          )}
          <div className="flex flex-wrap items-center gap-2">
            {multiline && (
              <label className="inline-flex min-h-8 cursor-pointer items-center rounded-lg border border-field/70 bg-surface px-2.5 py-1 text-xs font-semibold text-ink hover:bg-hover">
                {t('secret.file')}
                <input
                  type="file"
                  accept="application/json,.json"
                  className="sr-only"
                  onChange={(event) => {
                    const file = event.target.files?.[0];

                    if (file !== undefined) {
                      setReading(file.name);
                      void file.text().then((text) => {
                        setReading(null);
                        onChange(text);
                      });
                    }
                  }}
                />
              </label>
            )}
            {reading !== null && <span className="text-xs text-muted">{reading}</span>}
            <Button
              small
              onClick={() => {
                onChange(undefined);
              }}
            >
              {t('secret.cancel')}
            </Button>
          </div>
        </div>
      )}
      <p id={`${id}-hint`} className={hintClass}>
        {hints.join(' ')}
      </p>
      {error !== undefined && (
        <p id={`${id}-error`} className={errorClass}>
          {error}
        </p>
      )}
      <SourceActions stored={setting.stored} forgotten={forgotten} onForget={onForget} />
    </div>
  );
}

/**
 * One run-time setting with the input its type needs, the configuration's
 * value, and whether the value in force was stored here.
 */
export function SettingField(props: FieldProps) {
  const { setting, raw: draft, forgotten, error, onChange, onForget } = props;
  const i18n = useI18n();
  const { t } = i18n;
  const id = useId();

  if (setting.type === 'secret') {
    return <SecretField {...props} />;
  }

  const raw = draft ?? toRaw(setting, setting.value);
  const label = i18n.maybe(`setting.${setting.key}`) ?? setting.key;
  const shown = forgotten ? toRaw(setting, setting.default) : raw;
  const help = i18n.maybe(`help.${setting.key}`);
  const hints: string[] = [t('settings.default', { value: describe(setting, setting.default, i18n) })];

  if (help !== undefined) hints.unshift(help);
  if (isList(setting) && setting.choices.length === 0) hints.push(t('settings.lines'));
  // A setting with its own help says what empty means there, if anything.
  if (help === undefined && (setting.type === 'nullable_int' || setting.type === 'nullable_string')) hints.push(t('settings.nullable'));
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
  } else if (setting.choices.length > 0) {
    // One of the choices, in a select. A value outside them (a driver
    // since removed) stays listed, so the select shows what is in force.
    const value = shown as string;
    const options = setting.choices.includes(value) || value === '' ? setting.choices : [...setting.choices, value];

    input = (
      <>
        <label htmlFor={id} className={labelClass}>
          {label}
        </label>
        <select
          id={id}
          className={inputClass}
          value={value}
          {...common}
          onChange={(event) => {
            onChange(event.target.value);
          }}
        >
          {options.map((choice) => (
            <option key={choice} value={choice}>
              {i18n.maybe(`choice.${choice}`) ?? choice}
            </option>
          ))}
        </select>
      </>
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
      <SourceActions stored={setting.stored} forgotten={forgotten} onForget={onForget} />
    </div>
  );
}
