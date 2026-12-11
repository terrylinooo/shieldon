import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import type { Approval, ApprovalsPage } from '../src/api/types';
import { account, fakeFetch, renderPanel, session } from './helpers';

function approval(overrides: Partial<Approval> = {}): Approval {
  return {
    id: 7,
    tool: 'ban_ip',
    permission: 'rules:create',
    arguments: { ip: '203.0.113.5', seconds: null },
    note: 'Probing /wp-login.php for an hour.',
    status: 'pending',
    result: null,
    key: { prefix: 'shd_abcdefghij012345', name: 'claude', account_id: 1 },
    ip: '198.51.100.4',
    user_agent: 'claude-code/2.0',
    decided_by: null,
    decided_at: null,
    expires_at: '2026-12-13T09:00:00+00:00',
    created_at: '2026-12-12T09:00:00+00:00',
    can_approve: true,
    ...overrides,
  };
}

function page(data: Approval[] = [approval()], meta: Partial<ApprovalsPage['meta']> = {}): ApprovalsPage {
  return { data, meta: { total: data.length, page: 1, per_page: 25, last_page: 1, waiting: data.filter((item) => item.status === 'pending').length, ...meta } };
}

function item(text: string): HTMLElement {
  return screen.getByText(text).closest('li') as HTMLElement;
}

describe('ApprovalsPage', () => {
  it('lists what each agent asked for, why, with which key and until when', async () => {
    const { fetcher, calls } = fakeFetch({
      'GET /shieldon/api/approvals': {
        body: page([
          approval(),
          approval({ id: 8, arguments: { ip: '203.0.113.6', seconds: 600 }, note: null, ip: null }),
          approval({ id: 9, tool: 'unban_ip', permission: 'rules:delete', arguments: { ip: '203.0.113.7', reset_counters: true } }),
          approval({ id: 10, tool: 'unban_ip', permission: 'rules:delete', arguments: { ip: '203.0.113.8', reset_counters: false } }),
          approval({ id: 11, tool: 'sync_edge', permission: 'edge:sync', arguments: {}, can_approve: false }),
          approval({ id: 12, tool: 'ban_ip', arguments: {} }),
        ]),
      },
    });
    await renderPanel('/approvals', fetcher);

    expect(await screen.findByRole('list', { name: 'Requests' })).toBeInTheDocument();
    expect(screen.getByRole('heading', { level: 1, name: 'Approvals' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Approvals' })).toBeInTheDocument();
    expect(screen.getByText('6 waiting')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Waiting' })).toHaveAttribute('aria-pressed', 'true');
    expect(calls.find((call) => call.url.pathname === '/shieldon/api/approvals')?.url.search).toBe('?status=pending&page=1&per_page=25');

    const ban = item('Ban 203.0.113.5');
    expect(ban).toHaveTextContent('ban_ip · rules:create');
    expect(ban).toHaveTextContent('Probing /wp-login.php for an hour.');
    expect(ban).toHaveTextContent('claude shd_abcdefghij012345…');
    expect(ban).toHaveTextContent('198.51.100.4');
    expect(ban).toHaveTextContent('Expires');
    expect(within(ban).getByText('Waiting')).toBeInTheDocument();
    expect(item('Ban 203.0.113.6 for 10 minutes')).not.toHaveTextContent('reason');
    expect(item('Lift the ban on 203.0.113.7 and reset its counters')).toHaveTextContent('rules:delete');
    expect(screen.getByText('Lift the ban on 203.0.113.8')).toBeInTheDocument();
    expect(within(item('Sync the edge firewalls')).queryByRole('button', { name: /Approve/ })).toBeNull();
    expect(screen.getByText('Ban')).toBeInTheDocument();
  });

  it('approves a request after asking, and says so', async () => {
    let list = page();
    let rules: unknown[] = [];
    const { fetcher, calls } = fakeFetch({
      'GET /shieldon/api/rules': () => ({ body: { data: rules, meta: { total: rules.length, page: 1, per_page: 25, last_page: 1 } } }),
      'GET /shieldon/api/approvals': () => ({ body: list }),
      'POST /shieldon/api/approvals/7/approve': () => {
        list = page([]);
        rules = [{ ip: '203.0.113.5', type: 'deny', reason: 'manual_ban', created_at: '2026-12-12T09:30:00+00:00', expires_at: null, seconds_left: null, attempts: 0, last_attempt_at: null, edge: null }];
        return { body: { data: approval({ status: 'approved' }) } };
      },
    });
    await renderPanel('/rules', fetcher);
    const nav = screen.getByRole('navigation');
    expect(await screen.findByRole('heading', { level: 1, name: 'Rules' })).toBeInTheDocument();
    await userEvent.click(within(nav).getByRole('link', { name: 'Approvals' }));

    await userEvent.click(await screen.findByRole('button', { name: 'Approve: Ban 203.0.113.5' }));
    expect(screen.getByText('Ban 203.0.113.5 now, as you?')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Cancel' }));
    expect(calls.some((call) => call.method === 'POST')).toBe(false);

    await userEvent.click(screen.getByRole('button', { name: 'Approve: Ban 203.0.113.5' }));
    await userEvent.click(screen.getByRole('button', { name: 'Confirm' }));

    expect(await screen.findByText('Approved: Ban 203.0.113.5.')).toBeInTheDocument();
    expect(await screen.findByText('Nothing is waiting for approval.')).toBeInTheDocument();

    // The rules page shows the new ban at once, not after its stale time.
    await userEvent.click(within(nav).getByRole('link', { name: 'Rules' }));
    expect(await screen.findByText('203.0.113.5')).toBeInTheDocument();
  });

  it('rejects a request at once', async () => {
    const { fetcher, calls } = fakeFetch({
      'GET /shieldon/api/approvals': { body: page() },
      'POST /shieldon/api/approvals/7/reject': { body: { data: approval({ status: 'rejected' }) } },
    });
    await renderPanel('/approvals', fetcher);

    await userEvent.click(await screen.findByRole('button', { name: 'Reject: Ban 203.0.113.5' }));

    expect(await screen.findByText('Rejected: Ban 203.0.113.5.')).toBeInTheDocument();
    expect(calls.some((call) => call.method === 'POST' && call.url.pathname === '/shieldon/api/approvals/7/reject')).toBe(true);
  });

  it('says when a request could not be made', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/approvals': { body: page() },
      'POST /shieldon/api/approvals/7/approve': { status: 422, body: { message: 'Nothing was done: the key that asked for it has been revoked.' } },
    });
    await renderPanel('/approvals', fetcher);

    await userEvent.click(await screen.findByRole('button', { name: 'Approve: Ban 203.0.113.5' }));
    await userEvent.click(screen.getByRole('button', { name: 'Confirm' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('Nothing was done: the key that asked for it has been revoked.');
    expect(screen.getByRole('button', { name: 'Approve: Ban 203.0.113.5' })).toBeEnabled();
  });

  it('shows every request with how it was decided, page by page', async () => {
    const { fetcher, calls } = fakeFetch({
      'GET /shieldon/api/approvals': ({ url }) =>
        url.searchParams.get('status') === 'all'
          ? {
              body: page(
                [
                  approval({ status: 'approved', decided_by: 'admin', decided_at: '2026-12-12T09:30:00+00:00', can_approve: false }),
                  approval({ id: 8, status: 'failed', arguments: { ip: '203.0.113.6' }, result: { error: '203.0.113.6 is on the allow list, which a key may never ban.' }, decided_by: null, decided_at: '2026-12-12T09:30:00+00:00', can_approve: false }),
                  approval({ id: 9, status: 'expired', arguments: { ip: '203.0.113.7' }, can_approve: false }),
                  approval({ id: 10, status: 'rejected', arguments: { ip: '203.0.113.8' }, result: { error: 42 }, decided_by: 'ops', decided_at: '2026-12-12T09:30:00+00:00', can_approve: false }),
                ],
                { total: 60, last_page: 3, page: Number(url.searchParams.get('page')), waiting: 0 },
              ),
            }
          : { body: page([]) },
    });
    await renderPanel('/approvals', fetcher);

    expect(await screen.findByText('Nothing is waiting for approval.')).toBeInTheDocument();
    expect(screen.getByText('0 waiting')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'All' }));

    const approved = await waitFor(() => item('Ban 203.0.113.5'));
    expect(approved).toHaveTextContent('Approved');
    expect(approved).toHaveTextContent('Decided');
    expect(approved).toHaveTextContent('admin');
    expect(approved).not.toHaveTextContent('Expires');
    expect(item('Ban 203.0.113.6')).toHaveTextContent('Nothing was done: 203.0.113.6 is on the allow list, which a key may never ban.');
    expect(item('Ban 203.0.113.7')).toHaveTextContent('Expired');
    expect(item('Ban 203.0.113.8')).toHaveTextContent('Rejected');
    expect(item('Ban 203.0.113.8')).not.toHaveTextContent('Nothing was done');
    expect(screen.queryByRole('button', { name: /Approve/ })).toBeNull();

    await userEvent.click(screen.getByRole('button', { name: 'Next' }));
    await waitFor(() => {
      expect(calls.at(-1)?.url.searchParams.get('page')).toBe('2');
    });
  });

  it('says when no agent has asked for anything', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/approvals': { body: page([]) } });
    await renderPanel('/approvals', fetcher);

    await userEvent.click(await screen.findByRole('button', { name: 'All' }));

    expect(await screen.findByText('No agent has asked for anything yet.')).toBeInTheDocument();
  });

  it('shows a failure to load, and tries again', async () => {
    let fail = true;
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/approvals': () => (fail ? { status: 500, body: { message: 'Server Error' } } : { body: page() }),
    });
    await renderPanel('/approvals', fetcher);

    expect(await screen.findByRole('alert', {}, { timeout: 3000 })).toHaveTextContent('Server Error');
    fail = false;
    await userEvent.click(screen.getByRole('button', { name: 'Try again' }));

    expect(await screen.findByRole('list', { name: 'Requests' })).toBeInTheDocument();
  });

  it('is closed to those without approvals:view', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/auth/session': { body: session({ user: account({ role: 'viewer', permissions: ['dashboard:view'] }) }) },
      'GET /shieldon/api/dashboard': { body: {} },
    });
    await renderPanel('/approvals', fetcher);

    expect(await screen.findByText(/You do not have permission/)).toBeInTheDocument();
    expect(screen.queryByRole('link', { name: 'Approvals' })).toBeNull();
  });
});
