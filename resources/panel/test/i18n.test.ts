import { describe, expect, it } from 'vitest';
import { createI18n, DICTIONARIES, resolveLocale } from '../src/i18n';
import type { MessageKey } from '../src/i18n/en';

describe('i18n', () => {
  it('translates every message in every language', () => {
    const english = Object.keys(DICTIONARIES.en).sort();

    for (const [locale, messages] of Object.entries(DICTIONARIES)) {
      expect(Object.keys(messages).sort(), locale).toEqual(english);

      for (const [key, message] of Object.entries(messages)) {
        expect(message.trim(), `${locale}: ${key}`).not.toBe('');
        // Placeholders must survive translation.
        const placeholders = (text: string) => (text.match(/\{\w+\}/g) ?? []).sort();
        expect(placeholders(message), `${locale}: ${key}`).toEqual(placeholders((DICTIONARIES.en as Record<string, string>)[key] ?? ''));
      }
    }
  });

  it('picks the dictionary for a Laravel locale', () => {
    expect(resolveLocale('zh_TW')).toBe('zh_TW');
    expect(resolveLocale('zh-Hant-HK')).toBe('zh_TW');
    expect(resolveLocale('zh')).toBe('zh_CN');
    expect(resolveLocale('ja_JP')).toBe('ja');
    expect(resolveLocale('fr')).toBe('en');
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
});
