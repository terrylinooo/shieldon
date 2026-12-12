import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import { account, dashboard, fakeFetch, guest, mountPanel, renderPanel, session, viewer, fill } from './helpers';

const emptyPage = { data: [], meta: { total: 0, page: 1, per_page: 25, last_page: 1 } };

describe('signing in', () => {
  it('sends a guest to the login page, and signs in with a new session and token', async () => {
    const { fetcher, calls } = fakeFetch({
      'GET /shieldon/api/auth/session': { body: guest() },
      'POST /shieldon/api/auth/login': { body: session({ csrf_token: 'new-token' }) },
      'GET /shieldon/api/dashboard': { body: dashboard },
    });
    await renderPanel('/', fetcher);

    expect(await screen.findByRole('heading', { level: 1, name: 'Sign in' })).toBeInTheDocument();
    expect(window.location.pathname).toBe('/shieldon/login');
    expect(document.title).toBe('Sign in · Shieldon');
    expect(screen.getByRole('img', { name: 'Shieldon' })).toBeInTheDocument();
    expect(screen.queryByRole('navigation', { name: 'Main' })).toBeNull();

    const button = screen.getByRole('button', { name: 'Sign in' });
    expect(button).toBeDisabled();
    await userEvent.type(screen.getByLabelText('Username'), 'admin');
    await fill(screen.getByLabelText('Password'), 'correct horse battery');
    await userEvent.click(button);

    expect(await screen.findByRole('heading', { level: 1, name: 'Dashboard' })).toBeInTheDocument();
    expect(window.location.pathname).toBe('/shieldon');
    const login = calls.find((call) => call.url.pathname === '/shieldon/api/auth/login');
    expect(login?.body).toEqual({ username: 'admin', password: 'correct horse battery' });
    // The requests after sign-in carry the new token; wait for the last of them to be sent.
    await waitFor(() => {
      expect(calls.at(-1)?.headers).toMatchObject({ 'X-CSRF-TOKEN': 'new-token' });
    });
  });

  it('says the credentials do not match, without saying which, and clears the password', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/auth/session': { body: guest() },
      'POST /shieldon/api/auth/login': {
        status: 422,
        body: { message: 'x', errors: { username: ['These credentials do not match an account.'] } },
      },
    });
    await renderPanel('/login', fetcher);

    await userEvent.type(screen.getByLabelText('Username'), 'nobody');
    await fill(screen.getByLabelText('Password'), 'wrong password!');
    await userEvent.click(screen.getByRole('button', { name: 'Sign in' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('These credentials do not match an account.');
    expect(screen.getByLabelText('Password')).toHaveValue('');
    expect(screen.getByLabelText('Username')).toHaveValue('nobody');
  });

  it('says how long to wait after too many attempts, and names other failures', async () => {
    let answer = { status: 429, body: { message: 'Too many attempts. Try again in 42 seconds.', reason: 'throttled' } };
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/auth/session': { body: guest() },
      'POST /shieldon/api/auth/login': () => answer,
    });
    await renderPanel('/login', fetcher);

    await userEvent.type(screen.getByLabelText('Username'), 'admin');
    await userEvent.type(screen.getByLabelText('Password'), 'x');
    await userEvent.click(screen.getByRole('button', { name: 'Sign in' }));
    expect(await screen.findByRole('alert')).toHaveTextContent('Too many attempts. Try again in 42 seconds.');

    answer = { status: 500, body: { message: 'Server Error', reason: '' } };
    await userEvent.type(screen.getByLabelText('Password'), 'x');
    await userEvent.click(screen.getByRole('button', { name: 'Sign in' }));
    expect(await screen.findByText('Something went wrong: Server Error')).toBeInTheDocument();

    vi.mocked(fetcher).mockRejectedValueOnce(new TypeError('Failed to fetch'));
    await userEvent.type(screen.getByLabelText('Password'), 'x');
    await userEvent.click(screen.getByRole('button', { name: 'Sign in' }));
    expect(await screen.findByText('Something went wrong: Failed to fetch')).toBeInTheDocument();
  });

  it('asks for a code next when the account has a second factor, and can start over', async () => {
    let state = guest();
    const { fetcher, calls } = fakeFetch({
      'GET /shieldon/api/auth/session': () => ({ body: state }),
      'POST /shieldon/api/auth/login': () => {
        state = guest({ state: 'two_factor' });
        return { body: state };
      },
      'POST /shieldon/api/auth/two-factor': (call) =>
        (call.body as { code: string }).code === '123456'
          ? { body: session() }
          : { status: 422, body: { message: 'x', errors: { code: ['This code is not valid.'] } } },
      'POST /shieldon/api/auth/logout': () => ({ body: guest() }),
      'GET /shieldon/api/dashboard': { body: dashboard },
    });
    await renderPanel('/login', fetcher);

    await userEvent.type(screen.getByLabelText('Username'), 'admin');
    await fill(screen.getByLabelText('Password'), 'correct horse battery');
    await userEvent.click(screen.getByRole('button', { name: 'Sign in' }));

    expect(await screen.findByRole('heading', { level: 1, name: 'Two-factor authentication' })).toBeInTheDocument();
    const code = screen.getByLabelText('Code');
    expect(code).toHaveAccessibleDescription('The 6-digit code from the app, or one of your recovery codes.');
    expect(screen.getByRole('button', { name: 'Verify' })).toBeDisabled();

    await userEvent.type(code, '000000');
    await userEvent.click(screen.getByRole('button', { name: 'Verify' }));
    expect(await screen.findByText('This code is not valid.')).toBeInTheDocument();
    expect(code).toHaveAttribute('aria-invalid', 'true');
    expect(code).toHaveValue('');

    await userEvent.click(screen.getByRole('button', { name: 'Start over' }));
    expect(await screen.findByRole('heading', { level: 1, name: 'Sign in' })).toBeInTheDocument();
    expect(calls.some((call) => call.url.pathname === '/shieldon/api/auth/logout')).toBe(true);

    await userEvent.type(screen.getByLabelText('Username'), 'admin');
    await fill(screen.getByLabelText('Password'), 'correct horse battery');
    await userEvent.click(screen.getByRole('button', { name: 'Sign in' }));
    await userEvent.type(await screen.findByLabelText('Code'), '123456');
    await userEvent.click(screen.getByRole('button', { name: 'Verify' }));
    expect(await screen.findByRole('heading', { level: 1, name: 'Dashboard' })).toBeInTheDocument();
  });

  it('says how to create the first Owner when there is none', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/auth/session': { body: guest({ setup_required: true }) } });
    await renderPanel('/rules', fetcher);

    expect(await screen.findByRole('heading', { level: 1, name: 'No administrator yet' })).toBeInTheDocument();
    expect(screen.getByText('php artisan shieldon:admin create')).toBeInTheDocument();
    expect(screen.queryByLabelText('Password')).toBeNull();
  });

  it('leaves the login page for the panel once signed in', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { body: dashboard } });
    await renderPanel('/login', fetcher);

    expect(await screen.findByRole('heading', { level: 1, name: 'Dashboard' })).toBeInTheDocument();
    expect(window.location.pathname).toBe('/shieldon');
  });

  it('goes to the login page when the API says the session ended', async () => {
    let state = session();
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/auth/session': () => ({ body: state }),
      'GET /shieldon/api/dashboard': () => {
        state = guest();
        return { status: 401, body: { message: 'Unauthenticated.' } };
      },
    });
    await renderPanel('/', fetcher);

    expect(await screen.findByRole('heading', { level: 1, name: 'Sign in' })).toBeInTheDocument();
  });

  it('says so when it cannot tell who is signed in, and asks again', async () => {
    let answer: { status: number; body: unknown } = { status: 500, body: { message: 'Server Error' } };
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/auth/session': () => answer,
      'GET /shieldon/api/dashboard': { body: dashboard },
    });
    mountPanel('/', fetcher);

    // A server error is asked once more before it shows.
    expect(await screen.findByRole('alert', {}, { timeout: 3000 })).toHaveTextContent('Something went wrong: Server Error');
    answer = { status: 200, body: session() };
    await userEvent.click(screen.getByRole('button', { name: 'Try again' }));
    expect(await screen.findByRole('heading', { level: 1, name: 'Dashboard' })).toBeInTheDocument();
  });

  it('signs out from the account menu', async () => {
    const { fetcher, calls } = fakeFetch({
      'GET /shieldon/api/dashboard': { body: dashboard },
      'POST /shieldon/api/auth/logout': { body: guest({ csrf_token: 'guest-token' }) },
    });
    await renderPanel('/', fetcher);

    // Nothing of the account is left in the top bar.
    expect(within(screen.getByRole('banner')).queryByText('Ada Admin')).toBeNull();
    await userEvent.click(screen.getByRole('button', { name: 'Account menu: Ada Admin' }));
    await userEvent.click(screen.getByRole('menuitem', { name: 'Sign out' }));

    expect(await screen.findByRole('heading', { level: 1, name: 'Sign in' })).toBeInTheDocument();
    expect(calls.find((call) => call.url.pathname === '/shieldon/api/auth/logout')?.method).toBe('POST');
  });
});

describe('gate mode', () => {
  it('lets the app’s user in without the login page or the account menu', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/auth/session': { body: session({ mode: 'gate', user: null }) },
      'GET /shieldon/api/dashboard': { body: dashboard },
    });
    await renderPanel('/login', fetcher);

    expect(await screen.findByRole('heading', { level: 1, name: 'Dashboard' })).toBeInTheDocument();
    const nav = screen.getByRole('navigation', { name: 'Main' });
    expect(within(nav).queryByRole('link', { name: 'Account' })).toBeNull();
    expect(within(nav).getByRole('link', { name: 'Users' })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Sign out' })).toBeNull();
  });

  it('says the panel is closed to someone the gate refuses', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/auth/session': { body: guest({ mode: 'gate' }) } });
    await renderPanel('/', fetcher);

    expect(screen.getByRole('alert')).toHaveTextContent('You are not allowed to use the Shieldon panel.');
    expect(window.location.pathname).toBe('/shieldon/');
  });

  it('says the account page is for Shieldon accounts', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/auth/session': { body: session({ mode: 'gate', user: null }) },
    });
    await renderPanel('/account', fetcher);

    expect(screen.getByRole('alert')).toHaveTextContent('This panel signs in through the app');
  });
});

describe('permissions', () => {
  it('shows a Viewer only the pages it may see, without the buttons that change things', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/auth/session': { body: viewer() },
      'GET /shieldon/api/dashboard': { body: dashboard },
      'GET /shieldon/api/rules': { body: { data: [{ ip: '192.0.2.1', type: 'deny', reason: 'manual_ban', created_at: '2026-12-11T09:00:00+00:00', expires_at: null }], meta: { total: 1, page: 1, per_page: 25, last_page: 1 } } },
    });
    await renderPanel('/', fetcher);

    const nav = screen.getByRole('navigation', { name: 'Main' });
    expect(within(nav).getAllByRole('link').map((link) => link.textContent)).toEqual([
      'Dashboard',
      'Rules',
      'Logs',
      'Edge firewalls',
      'Rule components',
      'Settings',
    ]);

    await userEvent.click(within(nav).getByRole('link', { name: 'Rules' }));
    expect(await screen.findByRole('rowheader', { name: '192.0.2.1' })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Add rule' })).toBeNull();
    expect(screen.queryByRole('button', { name: /Edit/ })).toBeNull();
    expect(screen.queryByRole('button', { name: /Delete/ })).toBeNull();
  });

  it('says a page is closed to someone without its permission', async () => {
    const { fetcher, calls } = fakeFetch({ 'GET /shieldon/api/auth/session': { body: viewer() } });
    await renderPanel('/users', fetcher);

    expect(screen.getByRole('alert')).toHaveTextContent('You do not have permission to see this page.');
    expect(calls.some((call) => call.url.pathname === '/shieldon/api/users')).toBe(false);
  });

  it('opens on the first page the person may see when the dashboard is not one', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/auth/session': { body: session({ user: account({ role: 'viewer', permissions: ['logs:view'] }) }) },
      'GET /shieldon/api/logs': { body: emptyPage },
    });
    await renderPanel('/', fetcher);

    expect(await screen.findByRole('heading', { level: 1, name: 'Logs' })).toBeInTheDocument();
    expect(window.location.pathname).toBe('/shieldon/logs');
  });

  it('shows the dashboard notice to someone who may see no page at all', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/auth/session': { body: session({ user: account({ role: 'viewer', permissions: [] }) }) } });
    await renderPanel('/', fetcher);

    expect(screen.getByRole('alert')).toHaveTextContent('You do not have permission to see this page.');
    expect(within(screen.getByRole('navigation', { name: 'Main' })).queryAllByRole('link')).toEqual([]);
    // The account is still in reach, through its menu.
    expect(screen.getByRole('button', { name: 'Account menu: Ada Admin' })).toBeInTheDocument();
  });

  it('sends someone who still has to set up a second factor to its setup', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/auth/session': { body: session({ state: 'two_factor_setup' }) },
    });
    await renderPanel('/rules', fetcher);

    expect(screen.getByRole('heading', { level: 1, name: 'Set up two-factor authentication' })).toBeInTheDocument();
    await waitFor(() => {
      expect(screen.queryByRole('navigation', { name: 'Main' })).toBeNull();
    });
  });
});
