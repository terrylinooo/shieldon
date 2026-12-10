import { createContext, useContext, useMemo, type ReactNode } from 'react';
import en, { type MessageKey, type Messages } from './en';
import ja from './ja';
import zhCN from './zh_CN';
import zhTW from './zh_TW';

export const DICTIONARIES = { en, ja, zh_CN: zhCN, zh_TW: zhTW } satisfies Record<string, Messages>;

export type Locale = keyof typeof DICTIONARIES;

/** Own keys only: `in` would also take "constructor" or "toString". */
function isLocale(name: string): name is Locale {
  return Object.hasOwn(DICTIONARIES, name);
}

export type Params = Record<string, string | number>;

export interface I18n {
  locale: string;
  /** The BCP 47 tag for Intl and the lang attribute, such as "zh-TW". */
  tag: string;
  t: (key: MessageKey, params?: Params) => string;
  /** A message whose key is built at run time, or undefined when there is none. */
  maybe: (key: string, params?: Params) => string | undefined;
}

/**
 * The dictionary for a Laravel locale such as "zh_TW", "zh-Hant-TW" or
 * "ja_JP", falling back to the language and then to English.
 */
export function resolveLocale(locale: string): Locale {
  const normalized = locale.replace('-', '_');

  if (isLocale(normalized)) {
    return normalized;
  }

  const lower = normalized.toLowerCase();

  if (lower.startsWith('zh')) {
    return /hant|tw|hk|mo/.test(lower) ? 'zh_TW' : 'zh_CN';
  }

  const language = lower.replace(/_.*/, '');

  return isLocale(language) ? language : 'en';
}

function format(message: string, params: Params = {}): string {
  return message.replace(/\{(\w+)\}/g, (match, name: string) => {
    const value = params[name];
    return value === undefined ? match : String(value);
  });
}

export function createI18n(locale: string): I18n {
  const resolved = resolveLocale(locale);
  const messages: Messages = DICTIONARIES[resolved];
  const lookup = (key: string): string | undefined => (Object.hasOwn(messages, key) ? messages[key as MessageKey] : undefined);

  return {
    locale: resolved,
    tag: resolved.replace('_', '-'),
    t: (key, params) => format(lookup(key) ?? key, params),
    maybe: (key, params) => {
      const message = lookup(key);
      return message === undefined ? undefined : format(message, params);
    },
  };
}

const I18nContext = createContext<I18n>(createI18n('en'));

export function I18nProvider({ locale, children }: { locale: string; children: ReactNode }) {
  const i18n = useMemo(() => createI18n(locale), [locale]);

  return <I18nContext.Provider value={i18n}>{children}</I18nContext.Provider>;
}

export function useI18n(): I18n {
  return useContext(I18nContext);
}
