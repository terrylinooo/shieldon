import { act, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import { applyTheme } from '../src/theme';
import { dashboard, fakeFetch, renderPanel } from './helpers';

function render() {
  const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { body: dashboard } });
  renderPanel('/', fetcher);

  return screen.getByRole('combobox', { name: 'Theme' });
}

/** A system colour scheme the test can switch. */
function fakeSystem(dark: boolean) {
  const listeners = new Set<() => void>();
  const query = {
    get matches() {
      return dark;
    },
    addEventListener: (_: string, listener: () => void) => listeners.add(listener),
    removeEventListener: (_: string, listener: () => void) => listeners.delete(listener),
  };
  vi.spyOn(window, 'matchMedia').mockReturnValue(query as unknown as MediaQueryList);

  return {
    listeners,
    switchTo(next: boolean) {
      dark = next;
      act(() => {
        listeners.forEach((listener) => {
          listener();
        });
      });
    },
  };
}

describe('theme', () => {
  it('starts with the theme picked on an earlier visit', () => {
    window.localStorage.setItem('shieldon-panel-theme', 'dark');

    expect(render()).toHaveValue('dark');
    expect(document.documentElement).toHaveClass('dark');
    expect(document.documentElement.style.colorScheme).toBe('dark');
  });

  it('follows the system while set to system, and stops when a theme is picked', async () => {
    const system = fakeSystem(false);
    const select = render();

    expect(select).toHaveValue('system');
    expect(document.documentElement).not.toHaveClass('dark');

    system.switchTo(true);
    expect(document.documentElement).toHaveClass('dark');

    await userEvent.selectOptions(select, 'light');
    expect(document.documentElement).not.toHaveClass('dark');
    expect(system.listeners.size).toBe(0);

    await userEvent.selectOptions(select, 'system');
    expect(document.documentElement).toHaveClass('dark');
    expect(window.localStorage.getItem('shieldon-panel-theme')).toBeNull();
  });

  it('still switches when the browser refuses storage', async () => {
    const refuse = () => {
      throw new DOMException('Storage is off', 'SecurityError');
    };
    vi.spyOn(Storage.prototype, 'getItem').mockImplementation(refuse);
    vi.spyOn(Storage.prototype, 'setItem').mockImplementation(refuse);
    vi.spyOn(Storage.prototype, 'removeItem').mockImplementation(refuse);
    const select = render();

    expect(select).toHaveValue('system');

    await userEvent.selectOptions(select, 'dark');
    expect(document.documentElement).toHaveClass('dark');

    await userEvent.selectOptions(select, 'system');
    expect(select).toHaveValue('system');
  });

  it('is light in a browser that cannot tell the system theme', () => {
    const own = Object.getOwnPropertyDescriptor(window, 'matchMedia');
    Object.defineProperty(window, 'matchMedia', { configurable: true, value: undefined });

    try {
      const root = document.createElement('html');
      applyTheme('system', root);
      expect(root).not.toHaveClass('dark');
      expect(root.style.colorScheme).toBe('light');

      expect(render()).toHaveValue('system');
      expect(document.documentElement).not.toHaveClass('dark');
    } finally {
      if (own === undefined) {
        Reflect.deleteProperty(window, 'matchMedia');
      } else {
        Object.defineProperty(window, 'matchMedia', own);
      }
    }
  });
});
