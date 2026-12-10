import { screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { dashboard, fakeFetch, renderPanel } from './helpers';

describe('DashboardPage', () => {
  it('shows the rule counts, the blocked requests and the setup', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { body: dashboard } });
    renderPanel('/', fetcher);

    const rules = (await screen.findByRole('heading', { name: 'Active rules' })).closest('section') as HTMLElement;
    expect(within(rules).getByText('Banned').nextSibling).toHaveTextContent('5');

    const lastDay = screen.getByRole('heading', { name: 'Last 24 hours' }).closest('section') as HTMLElement;
    expect(within(lastDay).getByText('Denied').nextSibling).toHaveTextContent('12');
    expect(screen.getByRole('heading', { name: 'Last 7 days' })).toBeInTheDocument();
    expect(screen.getByText('FrequencyFilter')).toBeInTheDocument();
    expect(screen.getByText('1 hour')).toBeInTheDocument();
  });

  it('names each daily bar after the day its 24 hours end', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { body: dashboard } });
    renderPanel('/', fetcher);

    const chart = (await screen.findByRole('heading', { name: 'Blocked requests per day' })).closest('section') as HTMLElement;
    const bars = within(chart).getAllByRole('listitem');

    expect(bars).toHaveLength(7);
    expect(bars.at(-1)).toHaveTextContent('Dec 11');
    expect(bars.at(-1)?.getAttribute('title')).toMatch(/^Dec 10, 2026.* – Dec 11, 2026.*: 18$/);
    expect(bars[0]).toHaveTextContent('Dec 5');
  });

  it('says what went wrong and offers to try again', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { status: 403, body: { message: 'Forbidden' } } });
    renderPanel('/', fetcher);

    expect(await screen.findByRole('alert', {}, { timeout: 3000 })).toHaveTextContent(
      'You are not allowed to use the Shieldon panel.',
    );
    expect(screen.getByRole('button', { name: 'Try again' })).toBeInTheDocument();
  });
});
