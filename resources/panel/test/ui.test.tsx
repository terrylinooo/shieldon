import { renderHook } from '@testing-library/react';
import type { ReactNode } from 'react';
import { describe, expect, it } from 'vitest';
import { ApiError } from '../src/api/client';
import { useErrorMessage } from '../src/components/ui';
import { I18nProvider } from '../src/i18n';

function messages(locale = 'en') {
  const wrapper = ({ children }: { children: ReactNode }) => <I18nProvider locale={locale}>{children}</I18nProvider>;

  return renderHook(() => useErrorMessage(), { wrapper }).result.current;
}

describe('useErrorMessage', () => {
  it('names a refusal, an expired session and anything else', () => {
    const message = messages();

    expect(message(new ApiError(401, 'Unauthenticated.'))).toBe('You are signed out. Sign in again to go on.');
    expect(message(new ApiError(403, 'Forbidden'))).toBe('You do not have permission to do this.');
    expect(message(new ApiError(423, 'Confirm your password to continue.'))).toBe('Confirm your password to make this change.');
    expect(message(new ApiError(419, 'CSRF token mismatch.'))).toBe('Your session has expired. Reload the page and try again.');
    expect(message(new ApiError(500, 'Server Error'))).toBe('Something went wrong: Server Error');
    expect(message(new TypeError('Failed to fetch'))).toBe('Something went wrong: Failed to fetch');
    expect(message('offline')).toBe('Something went wrong: offline');
  });

  it('speaks the panel language', () => {
    expect(messages('ja')(new ApiError(419, ''))).not.toBe('Your session has expired. Reload the page and try again.');
  });
});
