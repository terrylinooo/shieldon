import { useQueryClient } from '@tanstack/react-query';
import { useId, useState, type SyntheticEvent } from 'react';
import { ApiError } from '../api/client';
import { useApi } from '../api/context';
import { keys, useAccount } from '../api/queries';
import { useAuth } from '../auth';
import { PageHeading } from '../components/Layout';
import { RecoveryCodes, TwoFactorSetup } from '../components/TwoFactorSetup';
import { Badge, Button, Card, Confirm, errorClass, ErrorNotice, hintClass, inputClass, labelClass, Loading, Notice, useErrorMessage } from '../components/ui';
import { formatDateTime } from '../format';
import { useI18n } from '../i18n';
import { AuthScreen } from './LoginPage';

function PasswordCard() {
  const { t } = useI18n();
  const api = useApi();
  const errorMessage = useErrorMessage();
  const id = useId();
  const [values, setValues] = useState({ current: '', password: '', confirmation: '' });
  const [errors, setErrors] = useState<Partial<Record<'current' | 'password' | 'general', string | undefined>>>({});
  const [saved, setSaved] = useState(false);
  const [pending, setPending] = useState(false);

  const submit = (event: SyntheticEvent) => {
    event.preventDefault();
    setPending(true);
    setErrors({});
    setSaved(false);
    api
      .changePassword(values.current, values.password, values.confirmation)
      .then((answer) => {
        api.setCsrfToken(answer.csrf_token);
        setPending(false);
        setSaved(true);
        setValues({ current: '', password: '', confirmation: '' });
      })
      .catch((failure: unknown) => {
        setPending(false);
        setErrors(
          failure instanceof ApiError && failure.status === 422
            ? { current: failure.field('current_password'), password: failure.field('password') }
            : { general: errorMessage(failure) },
        );
      });
  };

  const field = (name: 'current' | 'password' | 'confirmation', label: string, autoComplete: string, hint?: string) => {
    const error = name === 'confirmation' ? undefined : errors[name];

    return (
      <div>
        <label htmlFor={`${id}-${name}`} className={labelClass}>
          {label}
        </label>
        <input
          id={`${id}-${name}`}
          type="password"
          className={inputClass}
          value={values[name]}
          autoComplete={autoComplete}
          aria-invalid={error !== undefined}
          aria-describedby={error === undefined ? undefined : `${id}-${name}-error`}
          onChange={(event) => {
            setValues({ ...values, [name]: event.target.value });
          }}
        />
        {hint !== undefined && <p className={hintClass}>{hint}</p>}
        {error !== undefined && (
          <p id={`${id}-${name}-error`} className={errorClass}>
            {error}
          </p>
        )}
      </div>
    );
  };

  return (
    <Card title={t('account.password')} intro={t('account.passwordIntro')}>
      <form onSubmit={submit} noValidate className="grid max-w-md gap-4">
        {saved && <Notice tone="success">{t('account.passwordSaved')}</Notice>}
        {errors.general !== undefined && <Notice tone="error">{errors.general}</Notice>}
        {field('current', t('account.currentPassword'), 'current-password')}
        {field('password', t('account.newPassword'), 'new-password', t('account.passwordHint'))}
        {field('confirmation', t('account.confirmPassword'), 'new-password')}
        <Button type="submit" variant="primary" className="justify-self-start" disabled={pending || values.current === '' || values.password === ''}>
          {t('account.changePassword')}
        </Button>
      </form>
    </Card>
  );
}

function TwoFactorCard() {
  const { t } = useI18n();
  const api = useApi();
  const queries = useQueryClient();
  const errorMessage = useErrorMessage();
  const account = useAccount();
  const [mode, setMode] = useState<'idle' | 'setup' | 'disable'>('idle');
  const [codes, setCodes] = useState<string[] | null>(null);
  const [error, setError] = useState<string | null>(null);

  const refresh = async () => {
    setMode('idle');
    setCodes(null);
    await queries.invalidateQueries({ queryKey: keys.account });
    await queries.invalidateQueries({ queryKey: keys.session });
  };

  const run = (change: () => Promise<unknown>) => {
    setError(null);
    change().catch((failure: unknown) => {
      setMode('idle');
      setError(failure instanceof ApiError && failure.field('two_factor') !== undefined ? (failure.field('two_factor') as string) : errorMessage(failure));
    });
  };

  if (account.data === undefined) {
    return (
      <Card title={t('twoFactor.title')}>
        {account.isError ? <ErrorNotice error={account.error} /> : <Loading />}
      </Card>
    );
  }

  const state = account.data.two_factor;

  return (
    <Card
      title={t('twoFactor.title')}
      intro={t('twoFactor.intro')}
      action={<Badge tone={state.enabled ? 'good' : 'neutral'}>{state.enabled ? t('twoFactor.on') : t('twoFactor.off')}</Badge>}
    >
      <div className="grid gap-4">
        {error !== null && <Notice tone="error">{error}</Notice>}
        {codes !== null && (
          <RecoveryCodes
            codes={codes}
            onDone={() => {
              void refresh();
            }}
          />
        )}
        {codes === null && mode === 'setup' && (
          <TwoFactorSetup
            onDone={() => {
              void refresh();
            }}
            onCancel={() => {
              setMode('idle');
            }}
          />
        )}
        {codes === null && mode !== 'setup' && !state.enabled && (
          <>
            {state.required && <Notice tone="error">{t('twoFactor.requiredNotice')}</Notice>}
            <Button
              variant="primary"
              className="justify-self-start"
              onClick={() => {
                setMode('setup');
              }}
            >
              {t('twoFactor.start')}
            </Button>
          </>
        )}
        {codes === null && state.enabled && (
          <>
            <p className="text-sm text-muted">{t('twoFactor.recoveryLeft', { count: state.recovery_left })}</p>
            {mode === 'disable' ? (
              <Confirm
                label={t('twoFactor.turnOff')}
                pending={false}
                onConfirm={() => {
                  run(() => api.disableTwoFactor().then(refresh));
                }}
                onCancel={() => {
                  setMode('idle');
                }}
              >
                {t('twoFactor.turnOffConfirm')}
              </Confirm>
            ) : (
              <span className="flex flex-wrap gap-2">
                <Button
                  onClick={() => {
                    run(() =>
                      api.regenerateRecoveryCodes().then((answer) => {
                        setCodes(answer.recovery_codes);
                      }),
                    );
                  }}
                >
                  {t('twoFactor.regenerate')}
                </Button>
                {!state.required && (
                  <Button
                    variant="danger"
                    onClick={() => {
                      setMode('disable');
                    }}
                  >
                    {t('twoFactor.turnOff')}
                  </Button>
                )}
              </span>
            )}
          </>
        )}
      </div>
    </Card>
  );
}

export function SignOutButton({ className = '' }: { className?: string }) {
  const { t } = useI18n();
  const api = useApi();
  const { replace } = useAuth();

  return (
    <Button
      className={className}
      onClick={() => {
        void api.logout().then(replace);
      }}
    >
      {t('auth.signOut')}
    </Button>
  );
}

/**
 * The signed-in account's own page: who it is, its password, its second
 * factor, and signing out.
 */
export function AccountPage() {
  const { t, tag } = useI18n();
  const { session } = useAuth();
  const user = session.user;

  if (user === null) {
    return <Notice tone="error">{t('account.gate')}</Notice>;
  }

  return (
    <>
      <PageHeading title={t('account.title')} intro={t('account.intro')} aside={<SignOutButton />} />
      <div className="grid gap-6">
        <Card title={user.name} intro={`@${user.username}`} action={<Badge tone="info">{t(`role.${user.role}`)}</Badge>}>
          <p className="text-sm text-muted">
            {user.last_login_at === null
              ? t('account.firstSignIn')
              : t('account.lastSignIn', { time: formatDateTime(user.last_login_at, tag), ip: user.last_login_ip ?? '' })}
          </p>
        </Card>
        <PasswordCard />
        <TwoFactorCard />
      </div>
    </>
  );
}

/**
 * An Owner requires a second factor of the role: nothing else until it
 * is set up.
 */
export function RequiredSetupPage() {
  const queries = useQueryClient();

  return (
    <AuthScreen title="twoFactor.requiredTitle" intro="twoFactor.requiredIntro">
      <TwoFactorSetup
        onDone={() => {
          void queries.invalidateQueries({ queryKey: keys.session });
        }}
      />
      <div className="mt-6 border-t border-line pt-4">
        <SignOutButton />
      </div>
    </AuthScreen>
  );
}
