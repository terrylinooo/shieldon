import { useEffect, useId, useState, type ReactNode, type SyntheticEvent } from 'react';
import { ApiError } from '../api/client';
import { useApi } from '../api/context';
import { useAuth } from '../auth';
import { SHIELDON_LOGO, LogoImage } from '../components/Logo';
import { Button, cardClass, errorClass, hintClass, inputClass, labelClass, Notice, useErrorMessage } from '../components/ui';
import { useI18n } from '../i18n';
import type { MessageKey } from '../i18n/en';

/**
 * A page of its own, outside the panel's layout: the Shieldon logo over
 * one card, on the panel's canvas.
 */
export function AuthScreen({ title, intro, children }: { title: MessageKey; intro: MessageKey; children: ReactNode }) {
  const { t } = useI18n();

  useEffect(() => {
    document.title = `${t(title)} · ${t('app.title')}`;
  }, [title, t]);

  return (
    <div className="grid min-h-screen place-items-center bg-canvas px-4 py-10 text-ink">
      <main className="w-full max-w-md">
        <div className="mb-6 flex justify-center">
          <LogoImage src={SHIELDON_LOGO} alt={t('app.title')} />
        </div>
        <section className={`${cardClass} overflow-hidden`}>
          <div aria-hidden="true" className="h-[3px] bg-brand" />
          <div className="p-6 sm:p-8">
            <h1 className="text-2xl font-bold tracking-tight text-ink">{t(title)}</h1>
            <p className="mt-1.5 text-sm text-muted">{t(intro)}</p>
            <div className="mt-6">{children}</div>
          </div>
        </section>
      </main>
    </div>
  );
}

/**
 * The message of a failed sign-in: the field's, or how long to wait.
 */
function failureMessage(error: unknown, field: string, generic: (error: unknown) => string): string {
  if (error instanceof ApiError) {
    return error.field(field) ?? (error.status === 429 ? error.message : generic(error));
  }

  return generic(error);
}

function PasswordForm() {
  const { t } = useI18n();
  const api = useApi();
  const { replace } = useAuth();
  const errorMessage = useErrorMessage();
  const id = useId();
  const [username, setUsername] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [pending, setPending] = useState(false);

  const submit = (event: SyntheticEvent) => {
    event.preventDefault();
    setPending(true);
    setError(null);
    api
      .login(username, password)
      .then(replace)
      .catch((failure: unknown) => {
        setPending(false);
        setPassword('');
        setError(failureMessage(failure, 'username', errorMessage));
      });
  };

  return (
    <form onSubmit={submit} noValidate className="grid gap-4">
      {error !== null && <Notice tone="error">{error}</Notice>}
      <div>
        <label htmlFor={`${id}-username`} className={labelClass}>
          {t('auth.username')}
        </label>
        <input
          id={`${id}-username`}
          className={inputClass}
          value={username}
          autoComplete="username"
          autoCapitalize="none"
          spellCheck={false}
          autoFocus
          required
          onChange={(event) => {
            setUsername(event.target.value);
          }}
        />
      </div>
      <div>
        <label htmlFor={`${id}-password`} className={labelClass}>
          {t('auth.password')}
        </label>
        <input
          id={`${id}-password`}
          type="password"
          className={inputClass}
          value={password}
          autoComplete="current-password"
          required
          onChange={(event) => {
            setPassword(event.target.value);
          }}
        />
      </div>
      <Button type="submit" variant="primary" className="w-full" disabled={pending || username === '' || password === ''}>
        {t('auth.signIn')}
      </Button>
    </form>
  );
}

function CodeForm() {
  const { t } = useI18n();
  const api = useApi();
  const { replace } = useAuth();
  const errorMessage = useErrorMessage();
  const id = useId();
  const [code, setCode] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [pending, setPending] = useState(false);

  const submit = (event: SyntheticEvent) => {
    event.preventDefault();
    setPending(true);
    setError(null);
    api
      .twoFactorChallenge(code)
      .then(replace)
      .catch((failure: unknown) => {
        setPending(false);
        setCode('');
        setError(failureMessage(failure, 'code', errorMessage));
      });
  };

  return (
    <form onSubmit={submit} noValidate className="grid gap-4">
      <div>
        <label htmlFor={`${id}-code`} className={labelClass}>
          {t('auth.code')}
        </label>
        <input
          id={`${id}-code`}
          className={`${inputClass} font-mono tracking-widest`}
          value={code}
          inputMode="numeric"
          autoComplete="one-time-code"
          autoFocus
          aria-invalid={error !== null}
          aria-describedby={`${id}-hint${error === null ? '' : ` ${id}-error`}`}
          onChange={(event) => {
            setCode(event.target.value);
          }}
        />
        <p id={`${id}-hint`} className={hintClass}>
          {t('auth.codeHint')}
        </p>
        {error !== null && (
          <p id={`${id}-error`} className={errorClass}>
            {error}
          </p>
        )}
      </div>
      <div className="flex flex-wrap gap-2">
        <Button type="submit" variant="primary" className="flex-1" disabled={pending || code === ''}>
          {t('auth.verify')}
        </Button>
        <Button
          onClick={() => {
            void api.logout().then(replace);
          }}
        >
          {t('auth.startOver')}
        </Button>
      </div>
    </form>
  );
}

/**
 * The login page: the password, then a code when the account has a
 * second factor. Before the first Owner exists, it says how to create one.
 */
export function LoginPage() {
  const { t } = useI18n();
  const { session } = useAuth();

  if (session.setup_required) {
    return (
      <AuthScreen title="auth.noAdminTitle" intro="auth.noAdminIntro">
        <pre className="overflow-x-auto rounded-lg bg-subtle px-4 py-3 font-mono text-sm text-ink">php artisan shieldon:admin create</pre>
        <p className={hintClass}>{t('auth.noAdminHint')}</p>
      </AuthScreen>
    );
  }

  return session.state === 'two_factor' ? (
    <AuthScreen title="auth.codeTitle" intro="auth.codeIntro">
      <CodeForm />
    </AuthScreen>
  ) : (
    <AuthScreen title="auth.title" intro="auth.intro">
      <PasswordForm />
    </AuthScreen>
  );
}
