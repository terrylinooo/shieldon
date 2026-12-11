import { renderHook, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import { ApiClient, ApiError } from '../src/api/client';
import { useAuth } from '../src/auth';
import { account, ALL_PERMISSIONS, fakeFetch, renderPanel, session, fill } from './helpers';

const users = {
  data: [account()],
  matrix: [{ resource: 'dashboard', actions: ['view'], owner_only: false }],
  roles: { owner: ALL_PERMISSIONS, admin: [], operator: [], viewer: ['dashboard:view'] },
  policy: { roles: [] },
};

const locked = { status: 423, body: { message: 'Confirm your password to continue.', reason: 'confirm' } };

/** Answers 423 until the password is confirmed, as the server does. */
function sudo(extra: Parameters<typeof fakeFetch>[0] = {}) {
  let confirmed = false;

  return fakeFetch({
    'GET /shieldon/api/users': { body: users },
    'PUT /shieldon/api/users/two-factor-policy': () => (confirmed ? { body: { policy: { roles: ['owner'] } } } : locked),
    'POST /shieldon/api/auth/confirm': (call) => {
      const proof = call.body as { password?: string; code?: string };

      if (proof.password === 'my password!' || proof.code === '123456') {
        confirmed = true;
        return { body: { confirmed: true } };
      }

      return {
        status: 422,
        body: { message: 'x', errors: proof.code === undefined ? { password: ['The password is incorrect.'] } : { code: ['This code is not valid.'] } },
      };
    },
    ...extra,
  });
}

async function save(): Promise<HTMLElement> {
  await userEvent.click(await screen.findByRole('button', { name: 'Save requirement' }));
  return screen.findByRole('dialog', { name: 'Confirm it is you' });
}

describe('confirming the password for a sensitive change', () => {
  it('asks for the password in a dialog, then makes the change', async () => {
    const { fetcher, calls } = sudo();
    await renderPanel('/users', fetcher);

    const dialog = await save();
    expect(dialog).toHaveAttribute('aria-modal', 'true');
    expect(dialog).toHaveTextContent('You will not be asked for the next 15 minutes.');
    const password = within(dialog).getByLabelText('Password');
    expect(password).toHaveFocus();
    expect(within(dialog).getByRole('button', { name: 'Confirm' })).toBeDisabled();
    // Without a second factor there is no code to use instead.
    expect(within(dialog).queryByRole('button', { name: 'Use a code from the app instead' })).toBeNull();

    await userEvent.type(password, 'wrong');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Confirm' }));
    expect(await within(dialog).findByText('The password is incorrect.')).toBeInTheDocument();
    expect(password).toHaveAccessibleDescription('The password is incorrect.');

    await userEvent.clear(password);
    await fill(password, 'my password!');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Confirm' }));

    expect(await screen.findByText('The requirement is saved.')).toBeInTheDocument();
    expect(screen.queryByRole('dialog')).toBeNull();
    expect(calls.filter((call) => call.url.pathname === '/shieldon/api/users/two-factor-policy')).toHaveLength(2);
  });

  it('takes a code from the app instead, for an account with a second factor', async () => {
    const { fetcher } = sudo({ 'GET /shieldon/api/auth/session': { body: session({ user: account({ two_factor: true }) }) } });
    await renderPanel('/users', fetcher);

    const dialog = await save();
    await userEvent.click(within(dialog).getByRole('button', { name: 'Use a code from the app instead' }));
    await userEvent.type(within(dialog).getByLabelText('Code'), '000000');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Confirm' }));
    expect(await within(dialog).findByText('This code is not valid.')).toBeInTheDocument();

    await userEvent.click(within(dialog).getByRole('button', { name: 'Use your password instead' }));
    expect(within(dialog).getByLabelText('Password')).toHaveValue('');
    expect(within(dialog).queryByText('This code is not valid.')).toBeNull();
    await userEvent.click(within(dialog).getByRole('button', { name: 'Use a code from the app instead' }));
    await userEvent.type(within(dialog).getByLabelText('Code'), '123456');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Confirm' }));

    expect(await screen.findByText('The requirement is saved.')).toBeInTheDocument();
  });

  it('leaves the change undone when the dialog is cancelled', async () => {
    const { fetcher } = sudo();
    await renderPanel('/users', fetcher);

    const dialog = await save();
    await userEvent.click(within(dialog).getByRole('button', { name: 'Cancel' }));

    expect(await screen.findByText('Confirm your password to make this change.')).toBeInTheDocument();
    expect(screen.queryByRole('dialog')).toBeNull();
  });

  it('names a failure that is not about the password', async () => {
    const { fetcher } = sudo({ 'POST /shieldon/api/auth/confirm': { status: 429, body: { message: 'Too Many Attempts.' } } });
    await renderPanel('/users', fetcher);

    const dialog = await save();
    await fill(within(dialog).getByLabelText('Password'), 'my password!');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Confirm' }));

    expect(await within(dialog).findByText('Something went wrong: Too Many Attempts.')).toBeInTheDocument();
  });
});

describe('ApiClient and sudo mode', () => {
  it('gives the 423 back when no one can ask for the password', async () => {
    const { fetcher } = fakeFetch({ 'DELETE /shieldon/api/users/2': locked });
    const client = new ApiClient('/shieldon/api', 't', fetcher);

    await expect(client.deleteUser(2)).rejects.toMatchObject({ status: 423 });
  });

  it('sends the change once more after the password, and no more than that', async () => {
    const { fetcher, calls } = fakeFetch({ 'DELETE /shieldon/api/users/2': locked });
    const client = new ApiClient('/shieldon/api', 't', fetcher);
    const ask = vi.fn(() => Promise.resolve(true));
    client.whenConfirming(ask);

    await expect(client.deleteUser(2)).rejects.toBeInstanceOf(ApiError);
    expect(ask).toHaveBeenCalledTimes(1);
    expect(calls).toHaveLength(2);
  });

  it('tells who listens that the session ended, and stops telling once told to', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { status: 401, body: { message: 'Unauthenticated.' } } });
    const client = new ApiClient('/shieldon/api', 't', fetcher);
    const signedOut = vi.fn();
    client.whenSignedOut(signedOut);

    await expect(client.dashboard()).rejects.toMatchObject({ status: 401 });
    client.whenSignedOut(null);
    await expect(client.dashboard()).rejects.toMatchObject({ status: 401 });
    expect(signedOut).toHaveBeenCalledTimes(1);
  });
});

describe('useAuth', () => {
  it('says what is missing without an AuthProvider', () => {
    vi.spyOn(console, 'error').mockImplementation(() => undefined);

    expect(() => renderHook(() => useAuth())).toThrow('useAuth() needs an <AuthProvider>.');
  });
});
