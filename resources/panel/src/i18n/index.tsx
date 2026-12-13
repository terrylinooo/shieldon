import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import ar from './ar';
import de from './de';
import en, { type MessageKey, type Messages } from './en';
import es from './es';
import fr from './fr';
import id from './id';
import it from './it';
import ja from './ja';
import ko from './ko';
import ptBR from './pt_BR';
import ru from './ru';
import tr from './tr';
import vi from './vi';
import zhCN from './zh_CN';
import zhTW from './zh_TW';

/** By Laravel locale: the names of resources/lang/{locale} on the server. */
export const DICTIONARIES = {
  en,
  zh_TW: zhTW,
  zh_CN: zhCN,
  ja,
  ko,
  fr,
  de,
  es,
  pt_BR: ptBR,
  it,
  ru,
  tr,
  vi,
  id,
  ar,
} satisfies Record<string, Messages>;

export type Locale = keyof typeof DICTIONARIES;

export type Direction = 'ltr' | 'rtl';

export interface Language {
  locale: Locale;
  /** The language's name in itself, as the account menu lists it. */
  name: string;
  /** The BCP 47 tag for the lang attribute, such as "zh-TW". */
  lang: string;
  /**
   * The locale Intl formats dates and numbers in. Arabic keeps Western
   * digits ("latn"), as in the IP addresses, ports and times beside them.
   */
  intl: string;
  dir: Direction;
}

/** The languages the panel speaks, in the account menu's order. */
export const LANGUAGES: Language[] = [
  { locale: 'en', name: 'English', lang: 'en', intl: 'en', dir: 'ltr' },
  { locale: 'zh_TW', name: '繁體中文', lang: 'zh-TW', intl: 'zh-TW', dir: 'ltr' },
  { locale: 'zh_CN', name: '简体中文', lang: 'zh-CN', intl: 'zh-CN', dir: 'ltr' },
  { locale: 'ja', name: '日本語', lang: 'ja', intl: 'ja', dir: 'ltr' },
  { locale: 'ko', name: '한국어', lang: 'ko', intl: 'ko', dir: 'ltr' },
  { locale: 'fr', name: 'Français', lang: 'fr', intl: 'fr', dir: 'ltr' },
  { locale: 'de', name: 'Deutsch', lang: 'de', intl: 'de', dir: 'ltr' },
  { locale: 'es', name: 'Español', lang: 'es', intl: 'es', dir: 'ltr' },
  { locale: 'pt_BR', name: 'Português (Brasil)', lang: 'pt-BR', intl: 'pt-BR', dir: 'ltr' },
  { locale: 'it', name: 'Italiano', lang: 'it', intl: 'it', dir: 'ltr' },
  { locale: 'ru', name: 'Русский', lang: 'ru', intl: 'ru', dir: 'ltr' },
  { locale: 'tr', name: 'Türkçe', lang: 'tr', intl: 'tr', dir: 'ltr' },
  { locale: 'vi', name: 'Tiếng Việt', lang: 'vi', intl: 'vi', dir: 'ltr' },
  { locale: 'id', name: 'Bahasa Indonesia', lang: 'id', intl: 'id', dir: 'ltr' },
  { locale: 'ar', name: 'العربية', lang: 'ar', intl: 'ar-u-nu-latn', dir: 'rtl' },
];

/** Where the language picked in the account menu is kept, in this browser only. */
export const LOCALE_STORAGE_KEY = 'shieldon.locale';

/** Own keys only: `in` would also take "constructor" or "toString". */
function isLocale(name: string): name is Locale {
  return Object.hasOwn(DICTIONARIES, name);
}

export type Params = Record<string, string | number>;

export interface I18n {
  locale: Locale;
  /** The locale for Intl, such as "zh-TW" (see Language.intl). */
  tag: string;
  /** The BCP 47 tag for the lang attribute, such as "zh-TW". */
  lang: string;
  dir: Direction;
  t: (key: MessageKey, params?: Params) => string;
  /** A message whose key is built at run time, or undefined when there is none. */
  maybe: (key: string, params?: Params) => string | undefined;
  /** Speak another language from now on, in this browser. */
  setLocale: (locale: Locale) => void;
}

/**
 * The dictionary for a Laravel locale such as "zh_TW", "zh-Hant-TW",
 * "pt" or "ja_JP": the locale itself, else Chinese by script or region,
 * else the first of the language ("pt" is Brazilian Portuguese), else
 * English.
 */
export function resolveLocale(locale: string): Locale {
  const normalized = locale.replaceAll('-', '_');

  if (isLocale(normalized)) {
    return normalized;
  }

  const lower = normalized.toLowerCase();

  if (lower.startsWith('zh')) {
    return /hant|tw|hk|mo/.test(lower) ? 'zh_TW' : 'zh_CN';
  }

  const language = lower.replace(/_.*/, '');

  return LANGUAGES.find((entry) => entry.locale.toLowerCase().replace(/_.*/, '') === language)?.locale ?? 'en';
}

/** The text between the brace at $open and its match, and the index after the match; null when unbalanced. */
function braced(message: string, open: number): { inner: string; end: number } | null {
  let depth = 0;

  for (let index = open; index < message.length; index++) {
    if (message[index] === '{') {
      depth++;
    } else if (message[index] === '}' && --depth === 0) {
      return { inner: message.slice(open + 1, index), end: index + 1 };
    }
  }

  return null;
}

/**
 * The plural form for $value from ICU options such as
 * "one {# rule} other {# rules}": "=N" for an exact number, else the
 * language's category (Intl.PluralRules: zero, one, two, few, many),
 * else "other".
 */
function plural(options: string, value: string | number, intl: string): string | undefined {
  // A formatted number ("1,234", "1 234") counts by its digits.
  const count = typeof value === 'number' ? value : Number(value.replace(/\D/g, ''));
  const forms = new Map<string, string>();
  const selector = /\s*(=\d+|[a-z]+)\s*\{/gy;
  let match: RegExpExecArray | null;

  while ((match = selector.exec(options)) !== null) {
    // options came from a balanced outer braced() slice, so every "{" has a matching "}".
    const body = braced(options, selector.lastIndex - 1) as { inner: string; end: number };

    forms.set(match[1] as string, body.inner);
    selector.lastIndex = body.end;
  }

  return forms.get(`=${count}`) ?? forms.get(new Intl.PluralRules(intl).select(count)) ?? forms.get('other');
}

/**
 * Fills in "{name}" from $params, and "{name, plural, one {…} other {…}}"
 * (ICU's plural, with "#" for the value as given) with the form for the
 * value. A placeholder with no value stays as it is.
 */
export function formatMessage(message: string, params: Params, intl: string): string {
  let result = '';
  let index = 0;

  while (index < message.length) {
    const open = message.indexOf('{', index);
    const body = open === -1 ? null : braced(message, open);

    if (body === null) {
      return result + message.slice(index);
    }

    result += message.slice(index, open);
    index = body.end;

    const [, name = '', options] = /^\s*(\w+)\s*(?:,\s*plural\s*,([\s\S]*))?$/.exec(body.inner) ?? [];
    const value = params[name];
    const form = value === undefined ? undefined : options === undefined ? String(value) : plural(options, value, intl);

    result +=
      form === undefined
        ? message.slice(open, body.end)
        : options === undefined
          ? form
          : formatMessage(form.replace(/#/g, () => String(value)), params, intl);
  }

  return result;
}

export function createI18n(locale: string, setLocale: (locale: Locale) => void = () => undefined): I18n {
  const resolved = resolveLocale(locale);
  const language = LANGUAGES.find((entry) => entry.locale === resolved) as Language;
  const messages: Messages = DICTIONARIES[resolved];
  const lookup = (key: string): string | undefined => (Object.hasOwn(messages, key) ? messages[key as MessageKey] : undefined);

  return {
    locale: resolved,
    tag: language.intl,
    lang: language.lang,
    dir: language.dir,
    t: (key, params = {}) => formatMessage(lookup(key) ?? key, params, language.intl),
    maybe: (key, params = {}) => {
      const message = lookup(key);
      return message === undefined ? undefined : formatMessage(message, params, language.intl);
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
 * and dir attributes follow, so Arabic lays the panel out right to left.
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
    document.documentElement.lang = i18n.lang;
    document.documentElement.dir = i18n.dir;
  }, [i18n.lang, i18n.dir]);

  return <I18nContext.Provider value={i18n}>{children}</I18nContext.Provider>;
}

export function useI18n(): I18n {
  return useContext(I18nContext);
}
