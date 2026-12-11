import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import type { AccountDetails } from '../src/api/types';
import { account, dashboard, fakeFetch, guest, renderPanel, session, fill } from './helpers';

const URI = 'otpauth://totp/Shieldon%20%28Acme%29:admin?secret=JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP&issuer=Shieldon%20%28Acme%29';
const CODES = ['abcde-fghij', 'klmno-pqrst'];

function details(enabled: boolean, overrides: Partial<AccountDetails['two_factor']> = {}): AccountDetails {
  return { data: account({ two_factor: enabled }), two_factor: { enabled, required: false, recovery_left: enabled ? 10 : 0, ...overrides } };
}

function card(name: string): HTMLElement {
  return screen.getByRole('heading', { name }).closest('section') as HTMLElement;
}

describe('AccountPage', () => {
  it('says who is signed in, when and from where', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/account': { body: details(false) } });
    await renderPanel('/account', fetcher);

    expect(screen.getByRole('heading', { level: 1, name: 'Account' })).toBeInTheDocument();
    const me = card('Ada Admin');
    expect(me).toHaveTextContent('@admin');
    expect(me).toHaveTextContent('Owner');
    expect(me).toHaveTextContent('from 203.0.113.9');
  });

  it('leaves out an address it does not know', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/auth/session': { body: session({ user: account({ last_login_ip: null }) }) },
      'GET /shieldon/api/account': { body: details(false) },
    });
    await renderPanel('/account', fetcher);

    expect(screen.getByText(/^Last signed in .* from \.$/)).toBeInTheDocument();
  });

  it('says it is the first sign-in', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/auth/session': { body: session({ user: account({ last_login_at: null, last_login_ip: null }) }) },
      'GET /shieldon/api/account': { body: details(false) },
    });
    await renderPanel('/account', fetcher);

    expect(screen.getByText('This is your first sign-in.')).toBeInTheDocument();
  });

  it('changes the password and takes the new token', async () => {
    let answer: { status: number; body: unknown } = {
      status: 422,
      body: { message: 'x', errors: { current_password: ['The password is incorrect.'], password: ['The password field confirmation does not match.'] } },
    };
    const { fetcher, calls } = fakeFetch({
      'GET /shieldon/api/account': { body: details(false) },
      'PUT /shieldon/api/account/password': () => answer,
      'GET /shieldon/api/dashboard': { body: dashboard },
    });
    await renderPanel('/account', fetcher);

    const form = card('Password');
    const button = within(form).getByRole('button', { name: 'Change password' });
    expect(button).toBeDisabled();
    await fill(within(form).getByLabelText('Current password'), 'old password!');
    await fill(within(form).getByLabelText('New password'), 'a new long password');
    await fill(within(form).getByLabelText('New password again'), 'a new long passwort');
    await userEvent.click(button);

    expect(await within(form).findByText('The password is incorrect.')).toBeInTheDocument();
    expect(within(form).getByLabelText('Current password')).toHaveAccessibleDescription('The password is incorrect.');
    expect(within(form).getByText('The password field confirmation does not match.')).toBeInTheDocument();

    answer = { status: 500, body: { message: 'Server Error' } };
    await userEvent.click(button);
    expect(await within(form).findByRole('alert')).toHaveTextContent('Something went wrong: Server Error');

    answer = { status: 200, body: { csrf_token: 'after-change' } };
    await userEvent.click(button);
    expect(await within(form).findByText('Your password is changed.')).toBeInTheDocument();
    expect(calls.find((call) => call.method === 'PUT')?.body).toEqual({
      current_password: 'old password!',
      password: 'a new long password',
      password_confirmation: 'a new long passwort',
    });
    expect(within(form).getByLabelText('Current password')).toHaveValue('');

    await userEvent.click(screen.getByRole('link', { name: 'Dashboard' }));
    await screen.findByRole('heading', { level: 1, name: 'Dashboard' });
    expect(calls.at(-1)?.headers).toMatchObject({ 'X-CSRF-TOKEN': 'after-change' });
  });

  it('sets up a second factor with a QR code, a code and the recovery codes', async () => {
    let on = false;
    const { fetcher, calls } = fakeFetch({
      'GET /shieldon/api/account': () => ({ body: details(on) }),
      'POST /shieldon/api/account/two-factor': { body: { secret: 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', uri: URI } },
      'POST /shieldon/api/account/two-factor/confirm': (call) => {
        if ((call.body as { code: string }).code !== '123456') {
          return { status: 422, body: { message: 'x', errors: { code: ['This code is not valid.'] } } };
        }

        on = true;
        return { body: { recovery_codes: CODES } };
      },
    });
    await renderPanel('/account', fetcher);

    const box = await waitFor(() => {
      const found = card('Two-factor authentication');
      expect(within(found).getByText('Off')).toBeInTheDocument();
      return found;
    });
    await userEvent.click(within(box).getByRole('button', { name: 'Set up two-factor authentication' }));
    await userEvent.click(within(box).getByRole('button', { name: 'Cancel' }));
    await userEvent.click(within(box).getByRole('button', { name: 'Set up two-factor authentication' }));
    await userEvent.click(within(box).getByRole('button', { name: 'Set up two-factor authentication' }));

    const qr = await within(box).findByRole('img', { name: 'QR code for your authenticator app' });
    expect(qr.tagName.toLowerCase()).toBe('svg');
    expect(qr.querySelector('path')?.getAttribute('d')).toMatch(/^M\d+ \d+h1v1h-1z/);
    // The URI is drawn, never put in a URL or an attribute of its own.
    expect(document.body.innerHTML).not.toContain('otpauth');
    expect(within(box).getByText('JBSW Y3DP EHPK 3PXP JBSW Y3DP EHPK 3PXP')).toBeInTheDocument();

    await userEvent.type(within(box).getByLabelText('Code'), '000000');
    await userEvent.click(within(box).getByRole('button', { name: 'Turn on' }));
    expect(await within(box).findByText('This code is not valid.')).toBeInTheDocument();
    expect(within(box).getByLabelText('Code')).toHaveAccessibleDescription('Codes change every 30 seconds. This code is not valid.');

    await userEvent.type(within(box).getByLabelText('Code'), '123456');
    await userEvent.click(within(box).getByRole('button', { name: 'Turn on' }));
    const list = await within(box).findByRole('list', { name: 'Recovery codes' });
    expect(within(list).getAllByRole('listitem').map((item) => item.textContent)).toEqual(CODES);

    await userEvent.click(within(box).getByRole('button', { name: 'I have saved them' }));
    expect(await within(box).findByText('10 recovery codes left.')).toBeInTheDocument();
    expect(within(box).getByText('On')).toBeInTheDocument();
    expect(calls.filter((call) => call.url.pathname === '/shieldon/api/auth/session').length).toBeGreaterThan(1);
  });

  it('says why a second factor could not be set up', async () => {
    let answer: { status: number; body: unknown } = { status: 422, body: { message: 'x', errors: { two_factor: ['Two-factor authentication is already on.'] } } };
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/account': { body: details(false, { required: true }) }, 'POST /shieldon/api/account/two-factor': () => answer });
    await renderPanel('/account', fetcher);

    const box = await waitFor(() => {
      const found = card('Two-factor authentication');
      expect(within(found).getByText('An Owner requires two-factor authentication for your role.')).toBeInTheDocument();
      return found;
    });
    await userEvent.click(within(box).getByRole('button', { name: 'Set up two-factor authentication' }));
    await userEvent.click(within(box).getByRole('button', { name: 'Set up two-factor authentication' }));
    expect(await within(box).findByText('Two-factor authentication is already on.')).toBeInTheDocument();

    answer = { status: 500, body: { message: 'Server Error' } };
    await userEvent.click(within(box).getByRole('button', { name: 'Set up two-factor authentication' }));
    expect(await within(box).findByText('Something went wrong: Server Error')).toBeInTheDocument();
  });

  it('makes new recovery codes and turns the second factor off', async () => {
    let on = true;
    let regenerate: { status: number; body: unknown } = { status: 200, body: {} };
    let disable: { status: number; body?: unknown } = { status: 422, body: { message: 'x', errors: { two_factor: ['An Owner requires it.'] } } };
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/account': () => ({ body: details(on) }),
      'POST /shieldon/api/account/two-factor/recovery-codes': () => regenerate,
      'DELETE /shieldon/api/account/two-factor': () => {
        if (disable.status === 204) {
          on = false;
        }
        return disable;
      },
    });
    await renderPanel('/account', fetcher);

    const box = await waitFor(() => {
      const found = card('Two-factor authentication');
      expect(within(found).getByText('10 recovery codes left.')).toBeInTheDocument();
      return found;
    });
    regenerate = { status: 500, body: { message: 'Server Error' } };
    await userEvent.click(within(box).getByRole('button', { name: 'New recovery codes' }));
    expect(await within(box).findByText('Something went wrong: Server Error')).toBeInTheDocument();

    regenerate = { status: 200, body: { recovery_codes: CODES } };
    await userEvent.click(within(box).getByRole('button', { name: 'New recovery codes' }));
    expect(await within(box).findByRole('list', { name: 'Recovery codes' })).toHaveTextContent('abcde-fghij');
    await userEvent.click(within(box).getByRole('button', { name: 'I have saved them' }));

    await userEvent.click(await within(box).findByRole('button', { name: 'Turn off' }));
    const ask = within(box).getByRole('group', { name: 'Turn off' });
    await userEvent.click(within(ask).getByRole('button', { name: 'Cancel' }));
    await userEvent.click(within(box).getByRole('button', { name: 'Turn off' }));
    await userEvent.click(within(within(box).getByRole('group', { name: 'Turn off' })).getByRole('button', { name: 'Confirm' }));
    expect(await within(box).findByText('An Owner requires it.')).toBeInTheDocument();

    disable = { status: 204 };
    await userEvent.click(within(box).getByRole('button', { name: 'Turn off' }));
    await userEvent.click(within(within(box).getByRole('group', { name: 'Turn off' })).getByRole('button', { name: 'Confirm' }));
    expect(await within(box).findByRole('button', { name: 'Set up two-factor authentication' })).toBeInTheDocument();
  });

  it('offers no way to turn off a second factor an Owner requires', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/account': { body: details(true, { required: true }) } });
    await renderPanel('/account', fetcher);

    const box = card('Two-factor authentication');
    expect(await within(box).findByRole('button', { name: 'New recovery codes' })).toBeInTheDocument();
    expect(within(box).queryByRole('button', { name: 'Turn off' })).toBeNull();
  });

  it('says why the second factor did not load', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/account': { status: 403, body: { message: 'Forbidden' } } });
    await renderPanel('/account', fetcher);

    expect(await within(card('Two-factor authentication')).findByRole('alert')).toHaveTextContent('You do not have permission to do this.');
  });

  it('signs out from the page', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/account': { body: details(false) }, 'POST /shieldon/api/auth/logout': { body: guest() } });
    await renderPanel('/account', fetcher);

    await userEvent.click(within(screen.getByRole('main')).getByRole('button', { name: 'Sign out' }));
    expect(await screen.findByRole('heading', { level: 1, name: 'Sign in' })).toBeInTheDocument();
  });
});

describe('a second factor an Owner requires', () => {
  it('is set up before anything else, then the panel opens', async () => {
    let state = session({ state: 'two_factor_setup' });
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/auth/session': () => ({ body: state }),
      'POST /shieldon/api/account/two-factor': { body: { secret: 'JBSWY3DPEHPK3PXP', uri: URI } },
      'POST /shieldon/api/account/two-factor/confirm': () => {
        state = session();
        return { body: { recovery_codes: CODES } };
      },
      'GET /shieldon/api/dashboard': { body: dashboard },
    });
    await renderPanel('/', fetcher);

    expect(screen.getByRole('heading', { level: 1, name: 'Set up two-factor authentication' })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Cancel' })).toBeNull();
    await userEvent.click(screen.getByRole('button', { name: 'Set up two-factor authentication' }));
    await userEvent.type(await screen.findByLabelText('Code'), '123456');
    await userEvent.click(screen.getByRole('button', { name: 'Turn on' }));
    await userEvent.click(await screen.findByRole('button', { name: 'I have saved them' }));

    expect(await screen.findByRole('heading', { level: 1, name: 'Dashboard' })).toBeInTheDocument();
  });

  it('can be left by signing out', async () => {
    const { fetcher } = fakeFetch({
      'GET /shieldon/api/auth/session': { body: session({ state: 'two_factor_setup' }) },
      'POST /shieldon/api/auth/logout': { body: guest() },
    });
    await renderPanel('/', fetcher);

    await userEvent.click(screen.getByRole('button', { name: 'Sign out' }));
    expect(await screen.findByRole('heading', { level: 1, name: 'Sign in' })).toBeInTheDocument();
  });
});
