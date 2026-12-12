import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import en, { type MessageKey, type Messages } from './en';
import ja from './ja';
import zhCN from './zh_CN';
import zhTW from './zh_TW';

export const DICTIONARIES = { en, ja, zh_CN: zhCN, zh_TW: zhTW } satisfies Record<string, Messages>;

export type Locale = keyof typeof DICTIONARIES;

/** The languages the panel speaks, each named in itself, as the account menu lists them. */
export const LANGUAGES: { locale: Locale; name: string }[] = [
  { locale: 'en', name: 'English' },
  { locale: 'zh_TW', name: '繁體中文' },
  { locale: 'zh_CN', name: '简体中文' },
  { locale: 'ja', name: '日本語' },
];

/** Where the language picked in the account menu is kept, in this browser only. */
export const LOCALE_STORAGE_KEY = 'shieldon.locale';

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
  /** Speak another language from now on, in this browser. */
  setLocale: (locale: Locale) => void;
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

export function createI18n(locale: string, setLocale: (locale: Locale) => void = () => undefined): I18n {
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
    setLocale,
  };
}

/** The language picked in this browser, if any; storage a browser refuses counts as none. */
function storedLocale(): Locale | null {
  try {
    const stored = window.localStorage.getItem(LOCALE_STORAGE_KEY);

    return stored !== null && isLocale(stored) ? stored : null;
  } catch {
    return null;
  }
}

const I18nContext = createContext<I18n>(createI18n('en'));

/**
 * The app's locale (Laravel's) unless a language was picked in the
 * account menu, which is kept in this browser's storage. The page's lang
 * attribute follows.
 */
export function I18nProvider({ locale, children }: { locale: string; children: ReactNode }) {
  const [picked, setPicked] = useState<Locale | null>(storedLocale);
  const setLocale = useCallback((next: Locale) => {
    setPicked(next);

    try {
      window.localStorage.setItem(LOCALE_STORAGE_KEY, next);
    } catch {
      // Kept for this visit only.
    }
  }, []);
  const i18n = useMemo(() => createI18n(picked ?? locale, setLocale), [picked, locale, setLocale]);

  useEffect(() => {
    document.documentElement.lang = i18n.tag;
  }, [i18n.tag]);

  return <I18nContext.Provider value={i18n}>{children}</I18nContext.Provider>;
}

export function useI18n(): I18n {
  return useContext(I18nContext);
}
