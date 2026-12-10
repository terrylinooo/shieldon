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

  it('says what went wrong and offers to try again', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { status: 403, body: { message: 'Forbidden' } } });
    renderPanel('/', fetcher);

    expect(await screen.findByRole('alert', {}, { timeout: 3000 })).toHaveTextContent(
      'You are not allowed to use the Shieldon panel.',
    );
    expect(screen.getByRole('button', { name: 'Try again' })).toBeInTheDocument();
  });
});
