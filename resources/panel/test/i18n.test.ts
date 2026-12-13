import { describe, expect, it } from 'vitest';
import { createI18n, DICTIONARIES, formatMessage, LANGUAGES, resolveLocale } from '../src/i18n';
import type { MessageKey } from '../src/i18n/en';

/** The names a message fills in, once each: "{count}" and "{count, plural, …}" alike. */
function placeholders(text: string): string[] {
  return [...new Set([...text.matchAll(/\{\s*(\w+)\s*(?:\}|,\s*plural\s*,)/g)].map(([, name]) => name as string))].sort();
}

/** The selectors of a plural's options ("one", "=0"), skipping the forms' own braces. */
function topLevelSelectors(options: string): string[] {
  const selectors: string[] = [];
  let depth = 0;
  let word = '';

  for (const character of options) {
    if (character === '{') {
      if (depth++ === 0) selectors.push(word.trim());
    } else if (character === '}') {
      depth--;
      word = '';
    } else if (depth === 0) {
      word += character;
    }
  }

  return selectors;
}

describe('i18n', () => {
  it('translates every message in every language', () => {
    const english = Object.keys(DICTIONARIES.en).sort();

    for (const [locale, messages] of Object.entries(DICTIONARIES)) {
      expect(Object.keys(messages).sort(), locale).toEqual(english);

      const language = LANGUAGES.find((entry) => entry.locale === locale);
      const categories = new Intl.PluralRules(language?.intl).resolvedOptions().pluralCategories as string[];

      for (const [key, message] of Object.entries(messages)) {
        expect(message.trim(), `${locale}: ${key}`).not.toBe('');
        // Placeholders must survive translation, a plural's among them.
        expect(placeholders(message), `${locale}: ${key}`).toEqual(placeholders((DICTIONARIES.en as Record<string, string>)[key] ?? ''));

        // A plural has "other" and only the language's own categories.
        for (const [, options = ''] of message.matchAll(/\{\s*\w+\s*,\s*plural\s*,((?:[^{}]|\{(?:[^{}]|\{[^{}]*\})*\})*)\}/g)) {
          const selectors = topLevelSelectors(options);

          expect(selectors, `${locale}: ${key}`).toContain('other');
          expect(selectors.filter((selector) => !selector.startsWith('=') && !categories.includes(selector)), `${locale}: ${key}`).toEqual([]);
        }
      }
    }
  });

  it('picks the dictionary for a Laravel locale', () => {
    expect(resolveLocale('zh_TW')).toBe('zh_TW');
    expect(resolveLocale('zh-Hant-HK')).toBe('zh_TW');
    expect(resolveLocale('zh')).toBe('zh_CN');
    expect(resolveLocale('ja_JP')).toBe('ja');
    expect(resolveLocale('fr_CA')).toBe('fr');
    expect(resolveLocale('pt')).toBe('pt_BR');
    expect(resolveLocale('pt-PT')).toBe('pt_BR');
    expect(resolveLocale('ar_SA')).toBe('ar');
    expect(resolveLocale('nl')).toBe('en');
    expect(resolveLocale('en-US')).toBe('en');
    // Names every object has must not pass for a dictionary.
    expect(resolveLocale('constructor')).toBe('en');
    expect(resolveLocale('toString_US')).toBe('en');
    expect(createI18n('__proto__').t('nav.rules')).toBe('Rules');
    // Outside the provider there is no language to switch.
    const outside = createI18n('en');
    outside.setLocale('ja');
    expect(outside.locale).toBe('en');
  });

  it('fills in placeholders and knows which keys it has', () => {
    const i18n = createI18n('zh_TW');

    expect(i18n.tag).toBe('zh-TW');
    expect(i18n.t('common.pageOf', { page: 2, last: 5 })).toBe('第 2 頁，共 5 頁');
    expect(i18n.maybe('setting.app.custom')).toBeUndefined();
    expect(i18n.maybe('setting.captcha.driver')).toBe('驅動');
  });

  it('keeps a placeholder it has no value for, and a key it has no message for', () => {
    const i18n = createI18n('en');

    expect(i18n.t('common.pageOf', { page: 2 })).toBe('Page 2 of {last}');
    // A reason a newer server sends that this panel does not know yet.
    expect(i18n.t('reason.something_new' as MessageKey)).toBe('reason.something_new');
  });

  it('formats ICU plurals across locales and leaves malformed braces alone', () => {
    expect(formatMessage('{n, plural, =0 {none} one {# item} other {# items}}', { n: 0 }, 'en')).toBe('none');
    expect(formatMessage('{n, plural, one {# item} other {# items}}', { n: '1,234' }, 'en')).toBe('1,234 items');
    expect(formatMessage('{n, plural, zero {صفر} one {واحد} two {اثنان} few {# قليل} many {# كثير} other {# آخر}}', { n: 2 }, 'ar')).toBe('اثنان');
    expect(formatMessage('{n, plural, one {# item}}', { n: 5 }, 'en')).toBe('{n, plural, one {# item}}');
    expect(formatMessage('Hello {unclosed', { unclosed: 1 }, 'en')).toBe('Hello {unclosed');
    expect(formatMessage('{n, plural, one {# item} other {# unclosed', { n: 2 }, 'en')).toBe('{n, plural, one {# item} other {# unclosed');
    expect(formatMessage('{!not-a-name}', { n: 1 }, 'en')).toBe('{!not-a-name}');
  });
});
