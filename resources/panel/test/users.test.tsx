import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import type { Account, UsersOverview } from '../src/api/types';
import { ALL_PERMISSIONS, account, fakeFetch, renderPanel, VIEWER_PERMISSIONS, fill } from './helpers';

const matrix: UsersOverview['matrix'] = [
  { resource: 'dashboard', actions: ['view'], owner_only: false },
  { resource: 'rules', actions: ['view', 'create', 'update', 'delete'], owner_only: false },
  { resource: 'logs', actions: ['view', 'export'], owner_only: false },
  { resource: 'edge', actions: ['view', 'create', 'update', 'delete', 'sync', 'test'], owner_only: false },
  { resource: 'edge_credentials', actions: ['view', 'update'], owner_only: false },
  { resource: 'settings', actions: ['view', 'update'], owner_only: false },
  { resource: 'users', actions: ['view', 'create', 'update', 'delete'], owner_only: true },
  { resource: 'api_keys', actions: ['view', 'create', 'update', 'delete'], owner_only: false },
  { resource: 'audit', actions: ['view'], owner_only: false },
];

const ADMIN = ALL_PERMISSIONS.filter((permission) => !permission.startsWith('users:'));

const vic = account({ id: 2, username: 'viewer', name: 'Vic Viewer', role: 'viewer', permissions: VIEWER_PERMISSIONS, last_login_at: null, last_login_ip: null });
const otto = account({ id: 3, username: 'otto', name: 'Otto', role: 'operator', permissions: ['dashboard:view', 'rules:view'], custom: true, two_factor: true });

function overview(data: Account[] = [account(), vic, otto]): UsersOverview {
  return {
    data,
    matrix,
    roles: { owner: ALL_PERMISSIONS, admin: ADMIN, operator: ['dashboard:view', 'rules:view', 'rules:create'], viewer: VIEWER_PERMISSIONS },
    policy: { roles: ['owner'] },
  };
}

async function table(): Promise<HTMLElement> {
  return screen.findByRole('table', { name: 'Accounts' });
}

function row(name: string): HTMLElement {
  return screen.getByRole('rowheader', { name: new RegExp(name) }).closest('tr') as HTMLElement;
}

describe('UsersPage', () => {
  it('lists the accounts with their role, second factor and last sign-in', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/users': { body: overview() } });
    await renderPanel('/users', fetcher);

    expect(await table()).toBeInTheDocument();
    expect(screen.getByRole('heading', { level: 1, name: 'Users' })).toBeInTheDocument();
    expect(screen.getByText('3 in all')).toBeInTheDocument();
    expect(row('Ada Admin')).toHaveTextContent('Owner');
    expect(row('Vic Viewer')).toHaveTextContent('Viewer');
    expect(row('Vic Viewer')).toHaveTextContent('Never');
    expect(row('Otto')).toHaveTextContent('Custom');
    expect(row('Otto')).toHaveTextContent('On');
    // No one deletes their own account here, and only an account with a second factor has one to reset.
    expect(within(row('Ada Admin')).queryByRole('button', { name: 'Delete admin' })).toBeNull();
    expect(within(row('Ada Admin')).queryByRole('button', { name: 'Reset 2FA admin' })).toBeNull();
    expect(within(row('Otto')).getByRole('button', { name: 'Reset 2FA otto' })).toBeInTheDocument();
  });

  it('creates an account from a role preset, with boxes ticked by hand', async () => {
    let list = overview();
    const { fetcher, calls } = fakeFetch({
      'GET /shieldon/api/users': () => ({ body: list }),
      'POST /shieldon/api/users': (call) => {
        const created = account({ id: 4, username: 'olga', name: 'Olga', role: 'operator', custom: true });
        list = overview([...list.data, created]);
        return { status: 201, body: { data: created, sent: call.body } };
      },
    });
    await renderPanel('/users', fetcher);
    await table();

    await userEvent.click(screen.getByRole('button', { name: 'Add an account' }));
    const form = screen.getByRole('heading', { name: 'Add an account' }).closest('section') as HTMLElement;
    expect(within(form).getByRole('checkbox', { name: 'Dashboard: View' })).toBeChecked();
    expect(within(form).getByRole('checkbox', { name: 'Rules: Create' })).not.toBeChecked();
    expect(within(form).getByRole('checkbox', { name: 'Users: View' })).toBeDisabled();
    expect(within(form).getByText('Owners only')).toBeInTheDocument();

    await userEvent.type(within(form).getByLabelText('Username'), 'olga');
    await userEvent.type(within(form).getByLabelText('Display name'), 'Olga');
    await fill(within(form).getByLabelText('Password'), 'a long enough password');
    await userEvent.selectOptions(within(form).getByLabelText('Role'), 'operator');
    expect(within(form).getByRole('checkbox', { name: 'Rules: Create' })).toBeChecked();
    await userEvent.click(within(form).getByRole('checkbox', { name: 'Logs: Export' }));
    await userEvent.click(within(form).getByRole('checkbox', { name: 'Rules: Create' }));
    await userEvent.click(within(form).getByRole('button', { name: 'Create account' }));

    expect(await screen.findByText('The account olga is created.')).toBeInTheDocument();
    expect(calls.find((call) => call.method === 'POST')?.body).toEqual({
      name: 'Olga',
      role: 'operator',
      permissions: ['dashboard:view', 'rules:view', 'logs:export'],
      username: 'olga',
      password: 'a long enough password',
    });
    expect(await screen.findByRole('rowheader', { name: /Olga/ })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Create account' })).toBeNull();
  });

  it('ticks and fixes every box for an Owner', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/users': { body: overview() } });
    await renderPanel('/users', fetcher);
    await table();

    await userEvent.click(screen.getByRole('button', { name: 'Add an account' }));
    await userEvent.selectOptions(screen.getByLabelText('Role'), 'owner');

    for (const box of within(screen.getByRole('table', { name: 'Permissions' })).getAllByRole('checkbox')) {
      expect(box).toBeChecked();
      expect(box).toBeDisabled();
    }

    await userEvent.click(screen.getByRole('button', { name: 'Cancel' }));
    expect(screen.queryByRole('table', { name: 'Permissions' })).toBeNull();
  });

  it('shows the reasons next to the fields, and other failures above the buttons', async () => {
    let answer: { status: number; body: unknown } = {
      status: 422,
      body: {
        message: 'x',
        errors: {
          username: ['This username is taken.'],
          password: ['A password has at least 12 characters.'],
          name: ['A name has at most 100 characters.'],
          role: ['Pick a role.'],
          permissions: ['Not a permission.'],
        },
      },
    };
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/users': { body: overview() }, 'POST /shieldon/api/users': () => answer });
    await renderPanel('/users', fetcher);
    await table();

    await userEvent.click(screen.getByRole('button', { name: 'Add an account' }));
    await userEvent.click(screen.getByRole('button', { name: 'Create account' }));

    expect(await screen.findByText('This username is taken.')).toBeInTheDocument();
    expect(screen.getByLabelText('Username')).toHaveAccessibleDescription('This username is taken.');
    expect(screen.getByLabelText('Password')).toHaveAccessibleDescription(
      'At least 12 characters. A few unrelated words make a strong one. A password has at least 12 characters.',
    );
    expect(screen.getByLabelText('Role')).toHaveAccessibleDescription('Owners hold every permission and manage accounts. Pick a role.');
    expect(screen.getByText('Not a permission.')).toBeInTheDocument();
    expect(screen.getByText('A name has at most 100 characters.')).toBeInTheDocument();

    answer = { status: 403, body: { message: 'Forbidden' } };
    await userEvent.click(screen.getByRole('button', { name: 'Create account' }));
    expect(await screen.findByRole('alert')).toHaveTextContent('You do not have permission to do this.');
    expect(screen.queryByText('This username is taken.')).toBeNull();
  });

  it('edits an account, and says why the last Owner keeps its role', async () => {
    let answer: { status: number; body: unknown } = { status: 200, body: { data: { ...otto, role: 'viewer' } } };
    const { fetcher, calls } = fakeFetch({ 'GET /shieldon/api/users': { body: overview() }, 'PUT /shieldon/api/users/3': () => answer, 'PUT /shieldon/api/users/1': () => answer });
    await renderPanel('/users', fetcher);
    await table();

    await userEvent.click(within(row('Otto')).getByRole('button', { name: 'Edit otto' }));
    const form = screen.getByRole('heading', { name: 'Edit otto' }).closest('section') as HTMLElement;
    expect(within(form).queryByLabelText('Username')).toBeNull();
    expect(within(form).queryByLabelText('Password')).toBeNull();
    expect(within(form).getByLabelText('Display name')).toHaveValue('Otto');
    expect(within(form).getByRole('checkbox', { name: 'Rules: View' })).toBeChecked();
    expect(within(form).getByRole('checkbox', { name: 'Rules: Create' })).not.toBeChecked();

    await userEvent.click(within(form).getByRole('button', { name: 'Save' }));
    expect(await screen.findByText('The account otto is saved.')).toBeInTheDocument();
    expect(calls.find((call) => call.method === 'PUT')?.body).toEqual({ name: 'Otto', role: 'operator', permissions: ['dashboard:view', 'rules:view'] });

    answer = { status: 422, body: { message: 'x', errors: { role: ['The last Owner cannot be given another role.'] } } };
    await userEvent.click(within(row('Ada Admin')).getByRole('button', { name: 'Edit admin' }));
    await userEvent.selectOptions(screen.getByLabelText('Role'), 'admin');
    await userEvent.click(screen.getByRole('button', { name: 'Save' }));
    expect(await screen.findByText('The last Owner cannot be given another role.')).toBeInTheDocument();
  });

  it('sets a new password for an account', async () => {
    let answer: { status: number; body?: unknown } = { status: 422, body: { message: 'x', errors: { password: ['A password has at least 12 characters.'] } } };
    const { fetcher, calls } = fakeFetch({ 'GET /shieldon/api/users': { body: overview() }, 'PUT /shieldon/api/users/2/password': () => answer });
    await renderPanel('/users', fetcher);
    await table();

    await userEvent.click(within(row('Vic Viewer')).getByRole('button', { name: 'Password viewer' }));
    const field = screen.getByLabelText('New password');
    expect(screen.getByRole('button', { name: 'Set password' })).toBeDisabled();
    await userEvent.type(field, 'short');
    await userEvent.click(screen.getByRole('button', { name: 'Set password' }));
    expect(await screen.findByText('A password has at least 12 characters.')).toBeInTheDocument();
    expect(field).toHaveAccessibleDescription('A password has at least 12 characters.');

    answer = { status: 500, body: { message: 'Server Error' } };
    await userEvent.click(screen.getByRole('button', { name: 'Set password' }));
    expect(await screen.findByText('Something went wrong: Server Error')).toBeInTheDocument();

    answer = { status: 204 };
    await fill(field, ' but longer now');
    await userEvent.click(screen.getByRole('button', { name: 'Set password' }));
    expect(await screen.findByText('The password of viewer is changed.')).toBeInTheDocument();
    expect(calls.at(-1)?.body).toEqual({ password: 'short but longer now' });
    expect(screen.queryByLabelText('New password')).toBeNull();

    await userEvent.click(within(row('Vic Viewer')).getByRole('button', { name: 'Password viewer' }));
    await userEvent.click(screen.getByRole('button', { name: 'Cancel' }));
    expect(screen.queryByLabelText('New password')).toBeNull();
  });

  it('resets a second factor and deletes an account after asking', async () => {
    let list = overview();
    let deleted: { status: number; body?: unknown } = { status: 204 };
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/users': () => ({ body: list }),
      'DELETE /shieldon/api/users/3/two-factor': () => {
        list = overview([account(), vic, { ...otto, two_factor: false }]);
        return { status: 204 };
      },
      'DELETE /shieldon/api/users/2': () => deleted,
      'DELETE /shieldon/api/users/3': { status: 422, body: { message: 'x', errors: { account: ['The last Owner cannot be deleted.'] } } },
    });
    await renderPanel('/users', fetcher);
    await table();

    await userEvent.click(within(row('Otto')).getByRole('button', { name: 'Reset 2FA otto' }));
    const reset = screen.getByRole('group', { name: 'Reset 2FA' });
    expect(reset).toHaveTextContent('Turn off two-factor authentication for otto?');
    await userEvent.click(within(reset).getByRole('button', { name: 'Cancel' }));
    expect(screen.queryByRole('group', { name: 'Reset 2FA' })).toBeNull();

    await userEvent.click(within(row('Otto')).getByRole('button', { name: 'Reset 2FA otto' }));
    await userEvent.click(within(screen.getByRole('group', { name: 'Reset 2FA' })).getByRole('button', { name: 'Confirm' }));
    expect(await screen.findByText('Two-factor authentication of otto is off.')).toBeInTheDocument();
    await waitFor(() => {
      expect(within(row('Otto')).queryByRole('button', { name: 'Reset 2FA otto' })).toBeNull();
    });

    deleted = { status: 500, body: { message: 'Server Error' } };
    await userEvent.click(within(row('Vic Viewer')).getByRole('button', { name: 'Delete viewer' }));
    await userEvent.click(within(screen.getByRole('group', { name: 'Delete' })).getByRole('button', { name: 'Confirm' }));
    expect(await screen.findByText('Something went wrong: Server Error')).toBeInTheDocument();

    await userEvent.click(within(row('Otto')).getByRole('button', { name: 'Delete otto' }));
    expect(screen.getByRole('group', { name: 'Delete' })).toHaveTextContent('Delete the account otto?');
    await userEvent.click(within(screen.getByRole('group', { name: 'Delete' })).getByRole('button', { name: 'Confirm' }));
    expect(await screen.findByText('The last Owner cannot be deleted.')).toBeInTheDocument();

    deleted = { status: 204 };
    list = overview([account(), otto]);
    await userEvent.click(within(row('Vic Viewer')).getByRole('button', { name: 'Delete viewer' }));
    await userEvent.click(within(screen.getByRole('group', { name: 'Delete' })).getByRole('button', { name: 'Confirm' }));
    expect(await screen.findByText('The account viewer is deleted.')).toBeInTheDocument();
    await waitFor(() => {
      expect(screen.queryByRole('rowheader', { name: /Vic Viewer/ })).toBeNull();
    });
  });

  it('requires a second factor for the roles an Owner picks', async () => {
    let answer: { status: number; body: unknown } = { status: 200, body: { policy: { roles: ['owner', 'admin'] } } };
    const { fetcher, calls } = fakeFetch({ 'GET /shieldon/api/users': { body: overview() }, 'PUT /shieldon/api/users/two-factor-policy': () => answer });
    await renderPanel('/users', fetcher);
    await table();

    const card = screen.getByRole('heading', { name: 'Require two-factor authentication' }).closest('section') as HTMLElement;
    expect(within(card).getByRole('checkbox', { name: 'Owner' })).toBeChecked();
    await userEvent.click(within(card).getByRole('checkbox', { name: 'Admin' }));
    await userEvent.click(within(card).getByRole('checkbox', { name: 'Viewer' }));
    await userEvent.click(within(card).getByRole('checkbox', { name: 'Viewer' }));
    await userEvent.click(within(card).getByRole('button', { name: 'Save requirement' }));

    expect(await within(card).findByText('The requirement is saved.')).toBeInTheDocument();
    expect(calls.find((call) => call.method === 'PUT')?.body).toEqual({ roles: ['owner', 'admin'] });

    answer = { status: 403, body: { message: 'Forbidden' } };
    await userEvent.click(within(card).getByRole('button', { name: 'Save requirement' }));
    expect(await within(card).findByText('You do not have permission to do this.')).toBeInTheDocument();
  });

  it('says why the accounts did not load and loads them again when asked', async () => {
    let answer: { status: number; body: unknown } = { status: 403, body: { message: 'Forbidden' } };
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/users': () => answer });
    await renderPanel('/users', fetcher);

    expect(await screen.findByRole('alert')).toHaveTextContent('You do not have permission to do this.');
    expect(screen.queryByRole('button', { name: 'Add an account' })).toBeNull();
    answer = { status: 200, body: overview() };
    await userEvent.click(screen.getByRole('button', { name: 'Try again' }));
    expect(await table()).toBeInTheDocument();
  });
});
