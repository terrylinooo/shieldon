import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { dashboard, fakeFetch, renderPanel } from './helpers';

describe('Layout', () => {
  it('marks the current page and moves focus to the heading of the next one', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/dashboard': { body: dashboard },
      'GET /shieldon/api/rules': { body: { data: [], meta: { total: 0, page: 1, per_page: 25, last_page: 1 } } },
    });
    await renderPanel('/', fetcher);

    const nav = screen.getByRole('navigation', { name: 'Main' });
    expect(within(nav).getByRole('link', { name: 'Dashboard' })).toHaveAttribute('aria-current', 'page');

    await userEvent.click(within(nav).getByRole('link', { name: 'Rules' }));

    const heading = await screen.findByRole('heading', { level: 1, name: 'Rules' });
    expect(heading).toHaveFocus();
    expect(within(nav).getByRole('link', { name: 'Rules' })).toHaveAttribute('aria-current', 'page');
    expect(document.title).toBe('Rules · Shieldon');
    expect(window.location.pathname).toBe('/shieldon/rules');
  });

  it('offers no theme switcher: the panel is light only', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { body: dashboard } });
    await renderPanel('/', fetcher);

    expect(screen.queryByRole('combobox', { name: 'Theme' })).toBeNull();
    expect(document.documentElement).not.toHaveClass('dark');
  });

  it('shows the Shieldon logo at the top left, linking to the dashboard', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/dashboard': { body: dashboard },
      'GET /shieldon/api/logs': { body: { data: [], meta: { total: 0, page: 1, per_page: 25, last_page: 1 } } },
    });
    await renderPanel('/logs', fetcher);

    const logo = screen.getByRole('link', { name: 'Shieldon' });
    expect(logo.closest('aside')).not.toBeNull();
    expect(within(logo).getByRole('img', { name: 'Shieldon' })).toBeInTheDocument();
    // The brand has a box of its own above the menu, not a place in it.
    expect(logo.closest('nav')).toBeNull();
    const menu = screen.getByRole('navigation', { name: 'Main' });
    const brand = logo.parentElement?.parentElement as HTMLElement;
    expect(brand.compareDocumentPosition(menu) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    // It is as tall as the top bar, with the same stripe and bottom border,
    // so the two read as one header row; only the menu below it scrolls.
    const bar = screen.getByRole('banner');
    expect(logo.parentElement).toHaveClass('h-16');
    expect(bar.lastElementChild).toHaveClass('h-16');
    expect(brand).toHaveClass('shrink-0', 'border-b', 'border-line');
    expect(bar).toHaveClass('border-b', 'border-line');
    expect(brand.firstElementChild).toHaveClass('h-[3px]', 'bg-brand', 'bg-fixed');
    expect(bar.firstElementChild).toHaveClass('h-[3px]', 'bg-brand', 'bg-fixed');
    expect(logo.closest('aside')).toHaveClass('md:sticky', 'md:h-screen');
    expect(menu).toHaveClass('md:overflow-y-auto');
    expect(screen.getByRole('banner')).toHaveTextContent('Shieldon/Logs');

    await userEvent.click(logo);

    expect(await screen.findByRole('heading', { level: 1, name: 'Dashboard' })).toHaveFocus();
    expect(screen.getByRole('banner')).toHaveTextContent('Shieldon/Dashboard');
  });

  it('sends an unknown page to the dashboard', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { body: dashboard } });
    await renderPanel('/nowhere', fetcher);

    expect(await screen.findByRole('heading', { level: 1, name: 'Dashboard' })).toBeInTheDocument();
    expect(window.location.pathname).toBe('/shieldon');
  });

  it('offers a link that skips to the content', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { body: dashboard } });
    await renderPanel('/', fetcher);

    expect(screen.getByRole('link', { name: 'Skip to content' })).toHaveAttribute('href', '#shieldon-main');
  });

  it('speaks the app locale', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { body: dashboard } });
    await renderPanel('/', fetcher, 'zh_TW');

    expect(await screen.findByRole('heading', { level: 1, name: '總覽' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: '規則' })).toBeInTheDocument();
  });
});
