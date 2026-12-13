import { useQueryClient } from '@tanstack/react-query';
import { useId, useState, type SyntheticEvent } from 'react';
import { ApiError } from '../api/client';
import { useApi } from '../api/context';
import { keys, useUsers } from '../api/queries';
import type { Account, Role, UsersOverview } from '../api/types';
import { useAuth } from '../auth';
import { PageHeading } from '../components/Layout';
import { PermissionMatrix } from '../components/PermissionMatrix';
import { Glyph } from '../components/icons';
import {
  Badge,
  Button,
  Card,
  Confirm,
  errorClass,
  ErrorNotice,
  hintClass,
  inputClass,
  labelClass,
  Loading,
  Notice,
  rowClass,
  tableClass,
  tdClass,
  thClass,
  useErrorMessage,
} from '../components/ui';
import { formatDateTime } from '../format';
import { useI18n } from '../i18n';

const ROLES: Role[] = ['owner', 'admin', 'operator', 'viewer'];

type Message = { tone: 'success' | 'error'; text: string } | null;

type Errors = Partial<Record<'username' | 'name' | 'password' | 'role' | 'permissions' | 'account', string>>;

function errorsOf(failure: unknown): Errors | null {
  if (!(failure instanceof ApiError) || failure.status !== 422) {
    return null;
  }

  const errors: Errors = {};

  for (const field of ['username', 'name', 'password', 'role', 'permissions', 'account'] as const) {
    const message = failure.field(field);

    if (message !== undefined) {
      errors[field] = message;
    }
  }

  return errors;
}

function AccountForm({
  overview,
  editing,
  onDone,
  onCancel,
}: {
  overview: UsersOverview;
  editing: Account | null;
  onDone: (message: string) => void;
  onCancel: () => void;
}) {
  const { t } = useI18n();
  const api = useApi();
  const queries = useQueryClient();
  const errorMessage = useErrorMessage();
  const id = useId();
  const [username, setUsername] = useState('');
  const [name, setName] = useState(editing?.name ?? '');
  const [password, setPassword] = useState('');
  const [role, setRole] = useState<Role>(editing?.role ?? 'viewer');
  const [permissions, setPermissions] = useState<string[]>(editing?.permissions ?? overview.roles.viewer);
  const [errors, setErrors] = useState<Errors>({});
  const [failure, setFailure] = useState<string | null>(null);
  const [pending, setPending] = useState(false);

  const submit = (event: SyntheticEvent) => {
    event.preventDefault();
    setPending(true);
    setErrors({});
    setFailure(null);
    const input = { name, role, permissions };

    (editing === null ? api.createUser({ ...input, username, password }) : api.updateUser(editing.id, input))
      .then(async (saved) => {
        await queries.invalidateQueries({ queryKey: keys.users });
        await queries.invalidateQueries({ queryKey: keys.session });
        onDone(t(editing === null ? 'users.created' : 'users.updated', { name: saved.data.username }));
      })
      .catch((error: unknown) => {
        setPending(false);
        const fields = errorsOf(error);

        if (fields === null) {
          setFailure(errorMessage(error));
        } else {
          setErrors(fields);
        }
      });
  };

  const text = (field: 'username' | 'name' | 'password', label: string, value: string, set: (value: string) => void, hint?: string) => (
    <div>
      <label htmlFor={`${id}-${field}`} className={labelClass}>
        {label}
      </label>
      <input
        id={`${id}-${field}`}
        type={field === 'password' ? 'password' : 'text'}
        className={inputClass}
        value={value}
        autoComplete={field === 'password' ? 'new-password' : 'off'}
        spellCheck={false}
        aria-invalid={errors[field] !== undefined}
        aria-describedby={[hint === undefined ? '' : `${id}-${field}-hint`, errors[field] === undefined ? '' : `${id}-${field}-error`].join(' ').trim() || undefined}
        onChange={(event) => {
          set(event.target.value);
        }}
      />
      {hint !== undefined && (
        <p id={`${id}-${field}-hint`} className={hintClass}>
          {hint}
        </p>
      )}
      {errors[field] !== undefined && (
        <p id={`${id}-${field}-error`} className={errorClass}>
          {errors[field]}
        </p>
      )}
    </div>
  );

  return (
    <Card title={editing === null ? t('users.add') : t('users.edit', { name: editing.username })} intro={t('users.formIntro')}>
      <form onSubmit={submit} noValidate className="grid gap-5">
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          {editing === null && text('username', t('auth.username'), username, setUsername)}
          {text('name', t('users.name'), name, setName)}
          {editing === null && text('password', t('auth.password'), password, setPassword, t('account.passwordHint'))}
          <div>
            <label htmlFor={`${id}-role`} className={labelClass}>
              {t('users.role')}
            </label>
            <select
              id={`${id}-role`}
              className={inputClass}
              value={role}
              aria-invalid={errors.role !== undefined}
              aria-describedby={errors.role === undefined ? `${id}-role-hint` : `${id}-role-hint ${id}-role-error`}
              onChange={(event) => {
                const next = event.target.value as Role;
                setRole(next);
                setPermissions(overview.roles[next]);
              }}
            >
              {ROLES.map((option) => (
                <option key={option} value={option}>
                  {t(`role.${option}`)}
                </option>
              ))}
            </select>
            <p id={`${id}-role-hint`} className={hintClass}>
              {t('users.roleHint')}
            </p>
            {errors.role !== undefined && (
              <p id={`${id}-role-error`} className={errorClass}>
                {errors.role}
              </p>
            )}
          </div>
        </div>
        <PermissionMatrix matrix={overview.matrix} value={permissions} owner={role === 'owner'} onChange={setPermissions} />
        {errors.permissions !== undefined && <p className={errorClass}>{errors.permissions}</p>}
        {failure !== null && <Notice tone="error">{failure}</Notice>}
        <div className="flex gap-2">
          <Button type="submit" variant="primary" disabled={pending}>
            {editing === null ? t('users.create') : t('users.save')}
          </Button>
          <Button onClick={onCancel}>{t('common.cancel')}</Button>
        </div>
      </form>
    </Card>
  );
}

function PasswordForm({ account, onDone, onCancel }: { account: Account; onDone: (message: string) => void; onCancel: () => void }) {
  const { t } = useI18n();
  const api = useApi();
  const errorMessage = useErrorMessage();
  const id = useId();
  const [password, setPassword] = useState('');
  const [error, setError] = useState<string | null>(null);

  const submit = (event: SyntheticEvent) => {
    event.preventDefault();
    setError(null);
    api
      .setUserPassword(account.id, password)
      .then(() => {
        onDone(t('users.passwordSet', { name: account.username }));
      })
      .catch((failure: unknown) => {
        setError(errorsOf(failure)?.password ?? errorMessage(failure));
      });
  };

  return (
    <Card title={t('users.setPassword', { name: account.username })} intro={t('users.setPasswordIntro')}>
      <form onSubmit={submit} noValidate className="flex flex-wrap items-start gap-3">
        <div className="w-full max-w-sm">
          <label htmlFor={`${id}-password`} className={labelClass}>
            {t('account.newPassword')}
          </label>
          <input
            id={`${id}-password`}
            type="password"
            className={inputClass}
            value={password}
            autoComplete="new-password"
            aria-invalid={error !== null}
            aria-describedby={error === null ? undefined : `${id}-error`}
            onChange={(event) => {
              setPassword(event.target.value);
            }}
          />
          {error !== null && (
            <p id={`${id}-error`} className={errorClass}>
              {error}
            </p>
          )}
        </div>
        <span className="flex gap-2 sm:pt-7">
          <Button type="submit" variant="primary" disabled={password === ''}>
            {t('users.setPasswordButton')}
          </Button>
          <Button onClick={onCancel}>{t('common.cancel')}</Button>
        </span>
      </form>
    </Card>
  );
}

function PolicyCard({ overview }: { overview: UsersOverview }) {
  const { t } = useI18n();
  const api = useApi();
  const queries = useQueryClient();
  const errorMessage = useErrorMessage();
  const [roles, setRoles] = useState<Role[]>(overview.policy.roles);
  const [message, setMessage] = useState<Message>(null);

  const save = () => {
    setMessage(null);
    api
      .updateTwoFactorPolicy(roles)
      .then(async () => {
        await queries.invalidateQueries({ queryKey: keys.users });
        await queries.invalidateQueries({ queryKey: keys.session });
        setMessage({ tone: 'success', text: t('users.policySaved') });
      })
      .catch((failure: unknown) => {
        setMessage({ tone: 'error', text: errorMessage(failure) });
      });
  };

  return (
    <Card title={t('users.policy')} intro={t('users.policyIntro')}>
      <fieldset className="flex flex-wrap gap-x-6 gap-y-3">
        <legend className="sr-only">{t('users.policy')}</legend>
        {ROLES.map((role) => (
          <label key={role} className="inline-flex items-center gap-2 text-sm font-medium text-ink">
            <input
              type="checkbox"
              className="size-4 accent-accent"
              checked={roles.includes(role)}
              onChange={(event) => {
                setRoles(event.target.checked ? [...roles, role] : roles.filter((held) => held !== role));
              }}
            />
            {t(`role.${role}`)}
          </label>
        ))}
      </fieldset>
      <div className="mt-4 flex flex-wrap items-center gap-3">
        <Button variant="primary" onClick={save}>
          {t('users.policySave')}
        </Button>
        {message !== null && <Notice tone={message.tone}>{message.text}</Notice>}
      </div>
    </Card>
  );
}

function RowActions({
  account,
  self,
  onEdit,
  onPassword,
  onMessage,
}: {
  account: Account;
  self: boolean;
  onEdit: () => void;
  onPassword: () => void;
  onMessage: (message: Message) => void;
}) {
  const { t } = useI18n();
  const api = useApi();
  const queries = useQueryClient();
  const errorMessage = useErrorMessage();
  const [confirming, setConfirming] = useState<'delete' | 'reset' | null>(null);

  const run = (change: () => Promise<null>, text: string) => {
    change()
      .then(async () => {
        setConfirming(null);
        await queries.invalidateQueries({ queryKey: keys.users });
        onMessage({ tone: 'success', text });
      })
      .catch((failure: unknown) => {
        setConfirming(null);
        onMessage({ tone: 'error', text: errorsOf(failure)?.account ?? errorMessage(failure) });
      });
  };

  if (confirming !== null) {
    return (
      <Confirm
        label={confirming === 'delete' ? t('users.delete') : t('users.resetTwoFactor')}
        pending={false}
        onConfirm={() => {
          if (confirming === 'delete') {
            run(() => api.deleteUser(account.id), t('users.deleted', { name: account.username }));
          } else {
            run(() => api.resetUserTwoFactor(account.id), t('users.twoFactorReset', { name: account.username }));
          }
        }}
        onCancel={() => {
          setConfirming(null);
        }}
      >
        {confirming === 'delete' ? t('users.deleteConfirm', { name: account.username }) : t('users.resetConfirm', { name: account.username })}
      </Confirm>
    );
  }

  return (
    <span className="inline-flex flex-wrap gap-2">
      <Button small onClick={onEdit} aria-label={`${t('common.edit')} ${account.username}`}>
        {t('common.edit')}
      </Button>
      <Button small onClick={onPassword} aria-label={`${t('users.password')} ${account.username}`}>
        {t('users.password')}
      </Button>
      {account.two_factor && (
        <Button
          small
          onClick={() => {
            setConfirming('reset');
          }}
          aria-label={`${t('users.resetTwoFactor')} ${account.username}`}
        >
          {t('users.resetTwoFactor')}
        </Button>
      )}
      {!self && (
        <Button
          small
          variant="danger"
          onClick={() => {
            setConfirming('delete');
          }}
          aria-label={`${t('users.delete')} ${account.username}`}
        >
          {t('users.delete')}
        </Button>
      )}
    </span>
  );
}

/**
 * The panel's accounts, for Owners: add one, tick its permissions, set its
 * password, reset its second factor, delete it; and which roles must use a
 * second factor. Each change asks for the password again after 15 minutes.
 */
export function UsersPage() {
  const { t, tag } = useI18n();
  const { session } = useAuth();
  const users = useUsers();
  const [editing, setEditing] = useState<Account | 'new' | null>(null);
  const [password, setPassword] = useState<Account | null>(null);
  const [message, setMessage] = useState<Message>(null);

  const done = (text: string) => {
    setEditing(null);
    setPassword(null);
    setMessage({ tone: 'success', text });
  };

  return (
    <>
      <PageHeading
        title={t('users.title')}
        intro={t('users.intro')}
        aside={
          editing === null &&
          users.data !== undefined && (
            <Button
              variant="primary"
              onClick={() => {
                setEditing('new');
                setPassword(null);
                setMessage(null);
              }}
            >
              <Glyph name="plus" className="size-4" />
              {t('users.add')}
            </Button>
          )
        }
      />
      <div className="grid gap-6">
        {message !== null && <Notice tone={message.tone}>{message.text}</Notice>}
        {users.isPending && <Loading />}
        {users.isError && (
          <ErrorNotice
            error={users.error}
            onRetry={() => {
              void users.refetch();
            }}
          />
        )}
        {users.data !== undefined && (
          <>
            {editing !== null && (
              <AccountForm
                key={editing === 'new' ? 'new' : editing.id}
                overview={users.data}
                editing={editing === 'new' ? null : editing}
                onDone={done}
                onCancel={() => {
                  setEditing(null);
                }}
              />
            )}
            {password !== null && (
              <PasswordForm
                key={password.id}
                account={password}
                onDone={done}
                onCancel={() => {
                  setPassword(null);
                }}
              />
            )}
            <Card flush title={t('users.caption')} action={<Badge tone="info">{t('common.total', { count: users.data.data.length })}</Badge>}>
              <div className="overflow-x-auto">
                <table className={tableClass}>
                  <caption className="sr-only">{t('users.caption')}</caption>
                  <thead>
                    <tr>
                      <th scope="col" className={thClass}>
                        {t('auth.username')}
                      </th>
                      <th scope="col" className={thClass}>
                        {t('users.role')}
                      </th>
                      <th scope="col" className={thClass}>
                        {t('twoFactor.short')}
                      </th>
                      <th scope="col" className={`${thClass} hidden lg:table-cell`}>
                        {t('users.lastSignIn')}
                      </th>
                      <th scope="col" className={thClass}>
                        {t('rules.colActions')}
                      </th>
                    </tr>
                  </thead>
                  <tbody>
                    {users.data.data.map((account) => (
                      <tr key={account.id} className={rowClass}>
                        <th scope="row" className={`${tdClass} font-medium`}>
                          <span className="block">{account.name}</span>
                          <span className="block font-mono text-xs text-muted">@{account.username}</span>
                        </th>
                        <td className={tdClass}>
                          <span className="inline-flex flex-wrap gap-1.5">
                            <Badge tone={account.role === 'owner' ? 'info' : 'neutral'}>{t(`role.${account.role}`)}</Badge>
                            {account.custom && <Badge>{t('users.custom')}</Badge>}
                          </span>
                        </td>
                        <td className={tdClass}>
                          <Badge tone={account.two_factor ? 'good' : 'neutral'}>{account.two_factor ? t('twoFactor.on') : t('twoFactor.off')}</Badge>
                        </td>
                        <td className={`${tdClass} hidden whitespace-nowrap text-muted lg:table-cell`}>
                          {account.last_login_at === null ? t('common.never') : formatDateTime(account.last_login_at, tag)}
                        </td>
                        <td className={tdClass}>
                          <RowActions
                            account={account}
                            self={account.id === session.user?.id}
                            onEdit={() => {
                              setEditing(account);
                              setPassword(null);
                              setMessage(null);
                            }}
                            onPassword={() => {
                              setPassword(account);
                              setEditing(null);
                              setMessage(null);
                            }}
                            onMessage={setMessage}
                          />
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </Card>
            <PolicyCard key={users.data.policy.roles.join()} overview={users.data} />
          </>
        )}
      </div>
    </>
  );
}
