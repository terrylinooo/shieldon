import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { initials } from '../src/components/AccountMenu';
import { LOCALE_STORAGE_KEY } from '../src/i18n';
import { account, dashboard, fakeFetch, guest, renderPanel, session, viewer } from './helpers';

const MENU_BUTTON = 'Account menu: Ada Admin';

async function openMenu(): Promise<HTMLElement> {
  await userEvent.click(screen.getByRole('button', { name: MENU_BUTTON }));

  return screen.getByRole('menu');
}

/** Opens the languages beside the language item, and gives the submenu. */
async function openLanguages(menu: HTMLElement, name: RegExp = /^Language/): Promise<HTMLElement> {
  await userEvent.click(within(menu).getByRole('menuitem', { name }));

  return screen.getByRole('menu', { name });
}

describe('the account menu', () => {
  it('sits at the foot of the side column, with the avatar, the name and the role', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { body: dashboard } });
    await renderPanel('/', fetcher);

    const button = screen.getByRole('button', { name: MENU_BUTTON });
    expect(button.closest('aside')).not.toBeNull();
    expect(button).toHaveTextContent('AAAda AdminOwner');
    expect(button).toHaveAttribute('aria-haspopup', 'menu');
    expect(button).toHaveAttribute('aria-expanded', 'false');
    // Not in the main menu, and nothing of it in the top bar.
    const nav = screen.getByRole('navigation', { name: 'Main' });
    expect(within(nav).queryByRole('link', { name: 'Account' })).toBeNull();
    expect(within(nav).queryByRole('link', { name: 'API keys' })).toBeNull();
    expect(within(screen.getByRole('banner')).queryByRole('button')).toBeNull();
  });

  it('opens above the button with the account, the API keys, the languages and Sign out', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { body: dashboard } });
    await renderPanel('/', fetcher);

    const menu = await openMenu();

    expect(screen.getByRole('button', { name: MENU_BUTTON })).toHaveAttribute('aria-expanded', 'true');
    expect(screen.getByRole('button', { name: MENU_BUTTON })).toHaveAttribute('aria-controls', menu.id);
    expect(menu).toHaveClass('md:bottom-full');
    expect(menu).toHaveTextContent('Ada Admin@admin');
    expect(within(menu).getAllByRole('menuitem').map((item) => item.textContent)).toEqual(['Account', 'API keys', 'LanguageEnglish', 'Sign out']);
    expect(within(menu).getByRole('menuitem', { name: 'Account' })).toHaveAttribute('href', '/shieldon/account');
    expect(within(menu).getByRole('menuitem', { name: 'API keys' })).toHaveAttribute('href', '/shieldon/api-keys');
    // The languages are not listed until asked for.
    expect(within(menu).queryAllByRole('menuitemradio')).toEqual([]);
    // The first item has focus.
    expect(within(menu).getByRole('menuitem', { name: 'Account' })).toHaveFocus();
  });

  it('opens the languages in a submenu beside the language item, on the one in use', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { body: dashboard } });
    await renderPanel('/', fetcher);

    const menu = await openMenu();
    const item = within(menu).getByRole('menuitem', { name: /^Language/ });
    expect(item).toHaveAttribute('aria-haspopup', 'menu');
    expect(item).toHaveAttribute('aria-expanded', 'false');

    const languages = await openLanguages(menu);
    expect(item).toHaveAttribute('aria-expanded', 'true');
    expect(item).toHaveAttribute('aria-controls', languages.id);
    // Beside the item on the side the page reads towards, scrolling when the screen is short.
    expect(languages).toHaveClass('md:start-full', 'overflow-y-auto');
    expect(within(languages).getAllByRole('menuitemradio').map((radio) => [radio.textContent, radio.getAttribute('lang'), radio.getAttribute('aria-checked')])).toEqual([
      ['English', 'en', 'true'],
      ['繁體中文', 'zh-TW', 'false'],
      ['简体中文', 'zh-CN', 'false'],
      ['日本語', 'ja', 'false'],
      ['한국어', 'ko', 'false'],
      ['Français', 'fr', 'false'],
      ['Deutsch', 'de', 'false'],
      ['Español', 'es', 'false'],
      ['Português (Brasil)', 'pt-BR', 'false'],
      ['Italiano', 'it', 'false'],
      ['Русский', 'ru', 'false'],
      ['Türkçe', 'tr', 'false'],
      ['Tiếng Việt', 'vi', 'false'],
      ['Bahasa Indonesia', 'id', 'false'],
      ['العربية', 'ar', 'false'],
    ]);
    expect(within(languages).getByRole('menuitemradio', { name: 'English' })).toHaveFocus();
    // Only the menu's own items are among the menu's.
    expect(within(menu).getAllByRole('menuitem')).toHaveLength(4);

    // A click on the item closes it again, and the menu stays.
    await userEvent.click(item);
    expect(screen.queryByRole('menu', { name: /^Language/ })).toBeNull();
    expect(item).toHaveFocus();
    expect(screen.getByRole('menu')).toBe(menu);
  });

  it('moves through the languages with the keys, and leaves them with the left arrow or Escape', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { body: dashboard } });
    await renderPanel('/', fetcher);

    const menu = await openMenu();
    const item = within(menu).getByRole('menuitem', { name: /^Language/ });
    // The right arrow does nothing on another item.
    await userEvent.keyboard('{ArrowRight}');
    expect(screen.queryByRole('menu', { name: /^Language/ })).toBeNull();
    await userEvent.keyboard('{ArrowDown}{ArrowDown}');
    expect(item).toHaveFocus();
    await userEvent.keyboard('{ArrowRight}');

    const languages = screen.getByRole('menu', { name: /^Language/ });
    const radio = (name: string) => within(languages).getByRole('menuitemradio', { name });
    expect(radio('English')).toHaveFocus();
    await userEvent.keyboard('{ArrowUp}');
    expect(radio('العربية')).toHaveFocus();
    await userEvent.keyboard('{ArrowDown}');
    expect(radio('English')).toHaveFocus();
    await userEvent.keyboard('{End}');
    expect(radio('العربية')).toHaveFocus();
    await userEvent.keyboard('{Home}{ArrowDown}');
    expect(radio('繁體中文')).toHaveFocus();
    // Other keys are left alone, and do not reach the menu.
    await userEvent.keyboard('a');
    expect(radio('繁體中文')).toHaveFocus();

    await userEvent.keyboard('{ArrowLeft}');
    expect(screen.queryByRole('menu', { name: /^Language/ })).toBeNull();
    expect(item).toHaveFocus();
    // Escape closes only the submenu; a second one closes the menu.
    await userEvent.keyboard('{Enter}');
    expect(screen.getByRole('menu', { name: /^Language/ })).toBeInTheDocument();
    await userEvent.keyboard('{Escape}');
    expect(item).toHaveFocus();
    expect(screen.getByRole('menu')).toBe(menu);
    await userEvent.keyboard('{Escape}');
    expect(screen.queryByRole('menu')).toBeNull();

    // The menu opens again with the languages closed.
    await openLanguages(await openMenu());
    await userEvent.click(screen.getByRole('button', { name: MENU_BUTTON }));
    await openMenu();
    expect(screen.queryByRole('menu', { name: /^Language/ })).toBeNull();
  });

  it('reads right to left in Arabic: the left arrow opens the languages, the right one closes them', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { body: dashboard } });
    await renderPanel('/', fetcher, 'ar');

    await waitFor(() => {
      expect(document.documentElement).toHaveAttribute('dir', 'rtl');
    });
    expect(document.documentElement.lang).toBe('ar');
    await userEvent.click(screen.getByRole('button', { name: /Ada Admin/ }));
    const menu = screen.getByRole('menu');
    const item = within(menu)
      .getAllByRole('menuitem')
      .find((entry) => entry.getAttribute('aria-haspopup') === 'menu') as HTMLElement;

    await userEvent.keyboard('{ArrowDown}{ArrowDown}');
    expect(item).toHaveFocus();
    // The right arrow points away from the submenu here.
    await userEvent.keyboard('{ArrowRight}');
    expect(item).toHaveAttribute('aria-expanded', 'false');
    await userEvent.keyboard('{ArrowLeft}');
    expect(item).toHaveAttribute('aria-expanded', 'true');
    expect(screen.getByRole('menuitemradio', { name: 'العربية' })).toHaveFocus();
    await userEvent.keyboard('{ArrowRight}');
    expect(item).toHaveAttribute('aria-expanded', 'false');
    expect(item).toHaveFocus();

    // Back to a language read left to right.
    await userEvent.keyboard('{Enter}');
    await userEvent.click(screen.getByRole('menuitemradio', { name: 'English' }));
    await waitFor(() => {
      expect(document.documentElement).toHaveAttribute('dir', 'ltr');
    });
    expect(document.documentElement.lang).toBe('en');
  });

  it('goes to the account page and closes', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/dashboard': { body: dashboard },
      'GET /shieldon/api/account': { body: { data: account(), two_factor: { enabled: false, required: false, recovery_left: 0 } } },
    });
    await renderPanel('/', fetcher);

    await userEvent.click(within(await openMenu()).getByRole('menuitem', { name: 'Account' }));

    expect(await screen.findByRole('heading', { level: 1, name: 'Account' })).toBeInTheDocument();
    expect(screen.queryByRole('menu')).toBeNull();
    expect(screen.getByRole('banner')).toHaveTextContent('Shieldon/Account');
  });

  it('moves with the arrow keys, Home and End, chooses with Space, and closes on Escape', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { body: dashboard }, 'GET /shieldon/api/api-keys': { status: 500, body: {} } });
    await renderPanel('/', fetcher);

    const button = screen.getByRole('button', { name: MENU_BUTTON });
    button.focus();
    await userEvent.keyboard('{ArrowUp}');
    const menu = screen.getByRole('menu');
    expect(within(menu).getByRole('menuitem', { name: 'Sign out' })).toHaveFocus();
    await userEvent.keyboard('{ArrowDown}');
    expect(within(menu).getByRole('menuitem', { name: 'Account' })).toHaveFocus();
    await userEvent.keyboard('{ArrowUp}');
    expect(within(menu).getByRole('menuitem', { name: 'Sign out' })).toHaveFocus();
    await userEvent.keyboard('{Home}');
    expect(within(menu).getByRole('menuitem', { name: 'Account' })).toHaveFocus();
    await userEvent.keyboard('{End}');
    expect(within(menu).getByRole('menuitem', { name: 'Sign out' })).toHaveFocus();
    await userEvent.keyboard('{Home}{ArrowDown}');
    expect(within(menu).getByRole('menuitem', { name: 'API keys' })).toHaveFocus();
    await userEvent.keyboard('{Escape}');

    expect(screen.queryByRole('menu')).toBeNull();
    expect(button).toHaveFocus();
    expect(button).toHaveAttribute('aria-expanded', 'false');

    // Down opens it on the first item; Space on a link follows it.
    await userEvent.keyboard('{ArrowDown}');
    expect(within(screen.getByRole('menu')).getByRole('menuitem', { name: 'Account' })).toHaveFocus();
    await userEvent.keyboard('{ArrowDown}');
    await userEvent.keyboard(' ');
    expect(await screen.findByRole('heading', { level: 1, name: 'API keys' })).toBeInTheDocument();
  });

  it('ignores other keys, and Space on a button is the button\'s own', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { body: dashboard } });
    await renderPanel('/', fetcher);

    screen.getByRole('button', { name: MENU_BUTTON }).focus();
    await userEvent.keyboard('{Enter}');
    expect(screen.getByRole('menu')).toBeInTheDocument();
    await userEvent.keyboard('a');
    expect(within(screen.getByRole('menu')).getByRole('menuitem', { name: 'Account' })).toHaveFocus();
    await userEvent.keyboard('{End}{ArrowUp}');
    expect(screen.getByRole('menuitem', { name: /^Language/ })).toHaveFocus();
    await userEvent.keyboard(' ');
    await userEvent.keyboard('{Home}{ArrowDown}{ArrowDown}');
    expect(screen.getByRole('menuitemradio', { name: '简体中文' })).toHaveFocus();
    await userEvent.keyboard(' ');

    expect(await screen.findByRole('navigation', { name: '主菜单' })).toBeInTheDocument();
  });

  it('closes on a click outside or on Tab, without taking the focus', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { body: dashboard } });
    await renderPanel('/', fetcher);

    await openMenu();
    await userEvent.click(screen.getByRole('heading', { level: 1, name: 'Dashboard' }));
    expect(screen.queryByRole('menu')).toBeNull();

    await openMenu();
    await userEvent.tab();
    expect(screen.queryByRole('menu')).toBeNull();

    // A click inside does not close it.
    await openMenu();
    await userEvent.click(within(screen.getByRole('menu')).getByText('@admin'));
    expect(screen.getByRole('menu')).toBeInTheDocument();

    // The button closes it too.
    await userEvent.click(screen.getByRole('button', { name: MENU_BUTTON }));
    expect(screen.queryByRole('menu')).toBeNull();
  });

  it('switches the language, keeps it in this browser and checks it', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { body: dashboard } });
    const { unmount } = await renderPanel('/', fetcher);

    await userEvent.click(within(await openLanguages(await openMenu())).getByRole('menuitemradio', { name: '繁體中文' }));

    expect(await screen.findByRole('heading', { level: 1, name: '總覽' })).toBeInTheDocument();
    expect(document.documentElement.lang).toBe('zh-TW');
    expect(window.localStorage.getItem(LOCALE_STORAGE_KEY)).toBe('zh_TW');
    // Focus goes back to the button, now named in the new language.
    expect(screen.getByRole('button', { name: '帳號選單：Ada Admin' })).toHaveFocus();

    unmount();
    await renderPanel('/', fetcher, 'ja');
    expect(await screen.findByRole('heading', { level: 1, name: '總覽' })).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: '帳號選單：Ada Admin' }));
    // The item names the language in use, in itself.
    expect(screen.getByRole('menuitem', { name: /^語言/ })).toHaveTextContent('語言繁體中文');
    await openLanguages(screen.getByRole('menu'), /^語言/);
    expect(screen.getByRole('menuitemradio', { name: '繁體中文' })).toHaveAttribute('aria-checked', 'true');
    expect(screen.getByRole('menuitemradio', { name: '繁體中文' })).toHaveFocus();
    expect(screen.getByRole('menuitemradio', { name: '日本語' })).toHaveAttribute('lang', 'ja');
  });

  it('follows the app\'s locale when the stored language is unknown, or storage is refused', async () => {
    window.localStorage.setItem(LOCALE_STORAGE_KEY, 'klingon');
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { body: dashboard } });
    const { unmount } = await renderPanel('/', fetcher, 'ja');
    expect(await screen.findByRole('heading', { level: 1, name: 'ダッシュボード' })).toBeInTheDocument();
    unmount();

    const storage = Object.getOwnPropertyDescriptor(window, 'localStorage');
    Object.defineProperty(window, 'localStorage', {
      configurable: true,
      get() {
        throw new Error('denied');
      },
    });

    try {
      await renderPanel('/', fetcher, 'en');
      await userEvent.click(within(await openLanguages(await openMenu())).getByRole('menuitemradio', { name: '日本語' }));
      expect(await screen.findByRole('heading', { level: 1, name: 'ダッシュボード' })).toBeInTheDocument();
    } finally {
      Object.defineProperty(window, 'localStorage', storage as PropertyDescriptor);
    }
  });

  it('signs out', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/dashboard': { body: dashboard },
      'POST /shieldon/api/auth/logout': { body: guest() },
    });
    await renderPanel('/', fetcher);

    await userEvent.click(within(await openMenu()).getByRole('menuitem', { name: 'Sign out' }));

    expect(await screen.findByRole('heading', { level: 1, name: 'Sign in' })).toBeInTheDocument();
  });

  it('offers API keys only to an account that may see them', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/auth/session': { body: viewer() }, 'GET /shieldon/api/dashboard': { body: dashboard } });
    await renderPanel('/', fetcher);

    await userEvent.click(screen.getByRole('button', { name: 'Account menu: Vic Viewer' }));

    expect(within(screen.getByRole('menu')).getAllByRole('menuitem').map((item) => item.textContent)).toEqual(['Account', 'LanguageEnglish', 'Sign out']);
    expect(screen.getByRole('button', { name: 'Account menu: Vic Viewer' })).toHaveTextContent('Viewer');
  });

  it('names the app\'s user in gate mode, and offers only the language', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/auth/session': { body: session({ mode: 'gate', user: null, app_user: { name: 'Grace Hopper', detail: 'grace@example.com' } }) },
      'GET /shieldon/api/dashboard': { body: dashboard },
    });
    await renderPanel('/', fetcher);

    const button = screen.getByRole('button', { name: 'Account menu: Grace Hopper' });
    expect(button).toHaveTextContent('GHGrace Hoppergrace@example.com');
    await userEvent.click(button);

    const menu = screen.getByRole('menu');
    expect(within(menu).getAllByRole('menuitem').map((item) => item.textContent)).toEqual(['LanguageEnglish']);
    expect(within(await openLanguages(menu)).getAllByRole('menuitemradio')).toHaveLength(15);
    expect(within(menu).queryAllByRole('separator')).toHaveLength(1);
    expect(menu).toHaveTextContent('Grace Hoppergrace@example.com');
  });

  it('names an app user it knows nothing of', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/auth/session': { body: session({ mode: 'gate', user: null, app_user: { name: 'ops', detail: null } }) },
      'GET /shieldon/api/dashboard': { body: dashboard },
    });
    const { unmount } = await renderPanel('/', fetcher);

    expect(screen.getByRole('button', { name: 'Account menu: ops' })).toHaveTextContent('Signed in through the app');
    unmount();

    const { fetcher: older } = fakeFetch({
      'GET /shieldon/api/auth/session': { body: session({ mode: 'gate', user: null }) },
      'GET /shieldon/api/dashboard': { body: dashboard },
    });
    await renderPanel('/', older);

    await waitFor(() => {
      expect(screen.getByRole('button', { name: 'Account menu: App user' })).toHaveTextContent('AUApp userSigned in through the app');
    });
  });
});

describe('initials', () => {
  it('takes the first letter of the first two words, or of the only one', () => {
    expect(initials('Ada Admin')).toBe('AA');
    expect(initials('  grace  brewster hopper ')).toBe('GB');
    expect(initials('admin')).toBe('A');
    expect(initials('林小明')).toBe('林');
    expect(initials('   ')).toBe('?');
  });
});
