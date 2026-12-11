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
    renderPanel('/', fetcher);

    const nav = screen.getByRole('navigation', { name: 'Main' });
    expect(within(nav).getByRole('link', { name: 'Dashboard' })).toHaveAttribute('aria-current', 'page');

    await userEvent.click(within(nav).getByRole('link', { name: 'Rules' }));

    const heading = await screen.findByRole('heading', { level: 1, name: 'Rules' });
    expect(heading).toHaveFocus();
    expect(within(nav).getByRole('link', { name: 'Rules' })).toHaveAttribute('aria-current', 'page');
    expect(document.title).toBe('Rules · Shieldon');
    expect(window.location.pathname).toBe('/shieldon/rules');
  });

  it('switches to the dark theme and remembers it', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { body: dashboard } });
    renderPanel('/', fetcher);

    await userEvent.selectOptions(screen.getByRole('combobox', { name: 'Theme' }), 'dark');

    expect(document.documentElement).toHaveClass('dark');
    expect(window.localStorage.getItem('shieldon-panel-theme')).toBe('dark');

    await userEvent.selectOptions(screen.getByRole('combobox', { name: 'Theme' }), 'light');

    expect(document.documentElement).not.toHaveClass('dark');
  });

  it('keeps the focus outline on the theme picker', () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { body: dashboard } });
    renderPanel('/', fetcher);

    // The global :focus-visible outline must reach the select (WCAG 2.4.7).
    expect(screen.getByRole('combobox', { name: 'Theme' }).className).not.toMatch(/outline-none/);
  });

  it('shows the Shieldon logo at the top left, linking to the dashboard', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/dashboard': { body: dashboard },
      'GET /shieldon/api/logs': { body: { data: [], meta: { total: 0, page: 1, per_page: 25, last_page: 1 } } },
    });
    renderPanel('/logs', fetcher);

    const logo = screen.getByRole('link', { name: 'Shieldon' });
    expect(logo.closest('aside')).not.toBeNull();
    expect(logo.querySelector('svg')).toHaveAttribute('aria-hidden', 'true');
    expect(screen.getByRole('banner')).toHaveTextContent('Shieldon/Logs');

    await userEvent.click(logo);

    expect(await screen.findByRole('heading', { level: 1, name: 'Dashboard' })).toHaveFocus();
    expect(screen.getByRole('banner')).toHaveTextContent('Shieldon/Dashboard');
  });

  it('sends an unknown page to the dashboard', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { body: dashboard } });
    renderPanel('/nowhere', fetcher);

    expect(await screen.findByRole('heading', { level: 1, name: 'Dashboard' })).toBeInTheDocument();
    expect(window.location.pathname).toBe('/shieldon');
  });

  it('offers a link that skips to the content', () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { body: dashboard } });
    renderPanel('/', fetcher);

    expect(screen.getByRole('link', { name: 'Skip to content' })).toHaveAttribute('href', '#shieldon-main');
  });

  it('speaks the app locale', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { body: dashboard } });
    renderPanel('/', fetcher, 'zh_TW');

    expect(await screen.findByRole('heading', { level: 1, name: '總覽' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: '規則' })).toBeInTheDocument();
  });
});
