# Panel accounts

[All documentation](README.md)

The admin panel has accounts of its own, separate from your app's users.
This page covers creating them, signing in, roles and permissions,
two-factor authentication and the confirmation asked before sensitive
changes, and how to let your app's own users in through a gate instead.

## Creating accounts

Each account has a username, a password of at least 12 characters (hashed
with Laravel's `Hash`), a display name, a role and a set of permissions.
The first account is an Owner, and it can only be created on the server:

```bash
php artisan shieldon:admin create admin            # asks for the password twice, hidden
printf '%s\n' "$PASSWORD" | php artisan shieldon:admin create admin --password-stdin
```

| `shieldon:admin` | |
|---|---|
| `create {username} [--name=] [--role=owner] [--password-stdin]` | Create an account (Owner unless `--role` says `admin`, `operator` or `viewer`). |
| `password {username} [--password-stdin]` | Set a new password; the account is signed out everywhere. |
| `delete {username} [--force]` | Delete an account; the last Owner stays. |
| `list` | The accounts, their roles, second factor and last sign-in. |
| `reset-2fa {username}` | Turn off an account's second factor, for a lost phone. |

Passwords are read from a hidden prompt or from standard input, never
from an argument, and never echoed or logged. After the first Owner,
Owners add the others on the panel's Users page.

## Signing in

![The login page: the Shieldon logo over a white card with the username, the password and the Sign in button.](../images/panel-login.png)

The login page is at `{panel.path}/login` (`/shieldon/login`). A failed
sign-in says only that the credentials do not match, whether or not the
username exists; attempts are throttled per username and address and per
address. Signing in gives the session a new ID, keeps the account in a
session key of Shieldon's own (your app's `Auth` user is untouched), and
ends after `shieldon.panel.session_minutes` (30,
`SHIELDON_PANEL_SESSION_MINUTES`) idle minutes, or at once when the
password changes. Signing out is a POST.

Every sign-in, failed or not, is recorded in the
[audit log](admin-panel.md#audit-log).

## Roles and permissions

Each permission is an action on an area of the panel: `dashboard`,
`rules`, `logs`, `edge`, `edge_credentials`, `settings`, `components`,
`users`, `api_keys`, `approvals`, `audit` and `system`, with `view`,
`create`, `update`, `delete`, and `logs:export`, `edge:sync`, `edge:test`.
A role ticks its preset; every box stays editable per account, except
that an Owner holds every permission and only Owners hold the `users`
ones.

| Role | Preset |
|---|---|
| Owner | Everything, and the only role that manages accounts. |
| Admin | Everything but the accounts (the System page and the audit log included). |
| Operator | The rules, logs, edge firewalls, API keys and approvals; sees the dashboard, the settings, the rule components and whether credentials are set. |
| Viewer | Sees the dashboard, rules, logs, edge firewalls, settings, rule components and approvals, and whether credentials are set; changes nothing. |

The server checks the permission on every API call; the panel only hides
what an account may not use. Edge credentials are write-only: the panel
says whether one is set, never what it is. The last Owner can be neither
deleted nor given another role.

`audit:view` shows every account's role, permissions and sign-in
addresses (see [Audit log](admin-panel.md#audit-log)), even to an
account without `users:view`.

![The Users page: the accounts table with each person's role, two-factor authentication status, last sign-in and actions, and the card choosing which roles must use two-factor authentication.](../images/panel-users.png)

## Two-factor authentication

![The Account page: the signed-in account's summary, the password change form and the two-factor authentication card with its current status and setup button.](../images/panel-account.png)

On the Account page each person can change their password and turn on a
second factor: a TOTP code from an authenticator app (RFC 6238: 30
seconds, 6 digits), set up from a QR code drawn in the page, plus 10
single-use recovery codes shown once. Secrets are encrypted with your app
key, recovery codes are stored hashed, and a code is accepted once.

On the Users page an Owner can require a second factor of some roles
(those accounts set it up right after their password) and reset another
account's. `shieldon:admin reset-2fa` does the same from the server.

## Confirming sensitive changes

Changing accounts or permissions, edge credentials and second factors,
making an API key, and a [pipeline change that loosens the
firewall](rule-components.md#changes-that-loosen-the-firewall) ask for
the password (or a code) again when it was last given more than 15
minutes earlier. Until it is given, the server answers 423. This holds
with Shieldon's own accounts; in gate mode it is up to your app (below).

## Using your app's users instead

Set `SHIELDON_PANEL_AUTH=gate` (`shieldon.panel.auth`) to let your app's
signed-in users in through the `viewShieldon` gate, with no login page or
accounts of Shieldon's own, for single sign-on. Until you define the
gate, it refuses everyone. Define it in a service provider's `boot()`:

```php
use Illuminate\Support\Facades\Gate;

Gate::define('viewShieldon', fn (User $user) => $user->is_admin);
```

Whoever the gate lets in holds every permission but those on accounts.
Each permission is granted unless you define a gate named
`shieldon:<area>:<action>` for it; only the permissions with a gate
follow it:

```php
Gate::define('shieldon:rules:delete', fn (User $user) => $user->is_security_lead);
```

In gate mode the panel does not ask for the password again before a
sensitive change (sudo mode is the app's, as the second factor is). To
keep it, guard those permissions with a gate that wants a recent
confirmation through your app's `password.confirm` route:

```php
Gate::define('shieldon:edge_credentials:update', fn (User $user) => $user->is_admin
    && time() - session('auth.password_confirmed_at', 0) < config('auth.password_timeout', 10800));
```

To send guests to the app's login page instead of a 403, add your
authentication middleware (`auth`) to `shieldon.panel.middleware`, in
gate mode only; in `shieldon` mode leave it out, or the app's login comes
before the panel's own.

The account menu shows the app's user by name (its `name`, `username` or
`email`) and offers only the language: the account, its password, second
factor and sign-out are your app's, and the panel has no session of its
own to end. The Users and Account pages are off. The API keys, the REST
API, the MCP server and the API docs belong to the panel's own accounts,
so they are not there in gate mode.

`php artisan shieldon:doctor` checks the mode, warns when no Owner exists
yet, and fails in gate mode while `viewShieldon` is undefined.

## See also

- [Admin panel](admin-panel.md).
- [Artisan commands](artisan.md): `shieldon:admin`.
