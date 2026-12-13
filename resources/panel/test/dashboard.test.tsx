import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import type { Dashboard } from '../src/api/types';
import { dashboard, fakeFetch, renderPanel, session, account } from './helpers';

describe('DashboardPage', () => {
  it('shows the rule counts, the blocked requests and the setup', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { body: dashboard } });
    await renderPanel('/', fetcher);

    const rules = (await screen.findByRole('heading', { name: 'Active rules' })).closest('section') as HTMLElement;
    expect(within(rules).getByText('Banned').closest('dt')?.nextElementSibling).toHaveTextContent('5');
    expect(within(rules).getByRole('link', { name: 'View rules' })).toHaveAttribute('href', '/shieldon/rules');

    // Each kind of blocked request: its count for the period, then for the last day.
    const denied = screen.getByRole('heading', { name: 'Denied' }).closest('section') as HTMLElement;
    expect(within(denied).getByText('Last 7 days').nextElementSibling).toHaveTextContent('80');
    expect(within(denied).getByText('Last 24 hours').nextElementSibling).toHaveTextContent('12 in the last 24 hours');
    const challenged = screen.getByRole('heading', { name: 'Challenged' }).closest('section') as HTMLElement;
    expect(within(challenged).getByText('Last 7 days').nextElementSibling).toHaveTextContent('30');

    const chart = screen.getByRole('heading', { name: 'Blocked requests per day' }).closest('section') as HTMLElement;
    expect(chart).toHaveTextContent('63 in all');
    expect(screen.getByRole('link', { name: 'Change settings' })).toHaveAttribute('href', '/shieldon/settings');
    expect(screen.getByText('IP addresses')).toBeInTheDocument();
    expect(screen.getByText('Request frequency')).toBeInTheDocument();
    expect(screen.getByText('1 hour')).toBeInTheDocument();
  });

  it('names each daily bar after the day its 24 hours end', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { body: dashboard } });
    await renderPanel('/', fetcher);

    const chart = (await screen.findByRole('heading', { name: 'Blocked requests per day' })).closest('section') as HTMLElement;
    const bars = within(chart).getAllByRole('listitem');

    expect(bars).toHaveLength(7);
    expect(bars.at(-1)).toHaveTextContent('Dec 11');
    expect(bars.at(-1)?.getAttribute('title')).toMatch(/^Dec 10, 2026.* – Dec 11, 2026.*: 18$/);
    expect(bars[0]).toHaveTextContent('Dec 5');
  });

  it('says what went wrong and offers to try again', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { status: 403, body: { message: 'Forbidden' } } });
    await renderPanel('/', fetcher);

    expect(await screen.findByRole('alert', {}, { timeout: 3000 })).toHaveTextContent(
      'You do not have permission to do this.',
    );
    expect(screen.getByRole('button', { name: 'Try again' })).toBeInTheDocument();
  });

  it('loads again when asked to try again', async () => {
    let answer: { status: number; body: unknown } = { status: 419, body: { message: 'CSRF token mismatch.' } };
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': () => answer });
    await renderPanel('/', fetcher);

    expect(await screen.findByRole('alert')).toHaveTextContent('Your session has expired.');

    answer = { status: 200, body: dashboard };
    await userEvent.click(screen.getByRole('button', { name: 'Try again' }));

    expect(await screen.findByRole('heading', { name: 'Active rules' })).toBeInTheDocument();
    expect(screen.queryByRole('alert')).not.toBeInTheDocument();
  });

  it('shows a firewall that is off and has blocked nothing', async () => {
    const quiet: Dashboard = {
      stats: { ...dashboard.stats, daily: dashboard.stats.daily.map((day) => ({ ...day, count: 0 })) },
      status: {
        enabled: false,
        stages: [],
        captcha_driver: null,
        temporary_ban_seconds: null,
        escalation: true,
        logs: false,
      },
    };
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { body: quiet } });
    await renderPanel('/', fetcher);

    const chart = (await screen.findByRole('heading', { name: 'Blocked requests per day' })).closest('section') as HTMLElement;
    expect(chart).toHaveTextContent('Nothing was blocked in this period.');
    expect(within(chart).queryAllByRole('listitem')).toHaveLength(0);

    const setup = screen.getByRole('heading', { name: 'Setup' }).closest('section') as HTMLElement;
    const value = (term: string) => within(setup).getByText(term).nextElementSibling;
    expect(value('Firewall')).toHaveTextContent('Off');
    expect(value('Logging')).toHaveTextContent('Off');
    expect(value('Temporary ban')).toHaveTextContent('Off');
    expect(value('Escalation to permanent bans')).toHaveTextContent('On');
    expect(value('CAPTCHA driver')).toHaveTextContent('—');
  });

  it('leaves the edge firewalls out for someone who may not see them', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/auth/session': { body: session({ user: account({ role: 'viewer', permissions: ['dashboard:view', 'rules:view'] }) }) },
      'GET /shieldon/api/dashboard': {
        body: {
          ...dashboard,
          status: { ...dashboard.status, stages: [...dashboard.status.stages, 'CustomStage'] },
        },
      },
    });
    await renderPanel('/', fetcher);

    expect(await screen.findByRole('heading', { name: 'Active rules' })).toBeInTheDocument();
    expect(screen.getByText('CustomStage')).toBeInTheDocument();
    expect(screen.queryByRole('heading', { name: 'Edge firewalls' })).toBeNull();
  });
});
