import { useEffect, useId, useState, type ReactNode, type SyntheticEvent } from 'react';
import { ApiError } from '../api/client';
import { useApi } from '../api/context';
import { useAuth } from '../auth';
import { useI18n } from '../i18n';
import { Button, cardClass, errorClass, inputClass, labelClass, useErrorMessage } from './ui';

/**
 * Sudo mode: when a sensitive change answers 423, asks for the password
 * (or a code from the app) in a dialog, then lets the change go again.
 */
export function ConfirmAccessProvider({ children }: { children: ReactNode }) {
  const api = useApi();
  const [settle, setSettle] = useState<((confirmed: boolean) => void) | null>(null);

  useEffect(() => {
    api.whenConfirming(
      () =>
        new Promise<boolean>((resolve) => {
          setSettle(() => resolve);
        }),
    );

    return () => {
      api.whenConfirming(null);
    };
  }, [api]);

  return (
    <>
      {children}
      {settle !== null && (
        <ConfirmAccessDialog
          onDone={(confirmed) => {
            settle(confirmed);
            setSettle(null);
          }}
        />
      )}
    </>
  );
}

function ConfirmAccessDialog({ onDone }: { onDone: (confirmed: boolean) => void }) {
  const { t } = useI18n();
  const api = useApi();
  const { session } = useAuth();
  const errorMessage = useErrorMessage();
  const id = useId();
  const [withCode, setWithCode] = useState(false);
  const [value, setValue] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [pending, setPending] = useState(false);
  const field = withCode ? 'code' : 'password';

  const submit = (event: SyntheticEvent) => {
    event.preventDefault();
    setPending(true);
    setError(null);
    api
      .confirm(withCode ? { code: value } : { password: value })
      .then(() => {
        onDone(true);
      })
      .catch((failure: unknown) => {
        setPending(false);
        setError(failure instanceof ApiError && failure.field(field) !== undefined ? (failure.field(field) as string) : errorMessage(failure));
      });
  };

  return (
    <div className="fixed inset-0 z-30 grid place-items-center bg-ink/30 p-4">
      <div role="dialog" aria-modal="true" aria-labelledby={`${id}-title`} className={`${cardClass} w-full max-w-md p-6`}>
        <h2 id={`${id}-title`} className="text-lg font-semibold tracking-tight text-ink">
          {t('confirm.title')}
        </h2>
        <p className="mt-1 text-sm text-muted">{t('confirm.intro')}</p>
        <form onSubmit={submit} noValidate className="mt-5 grid gap-4">
          <div>
            <label htmlFor={`${id}-${field}`} className={labelClass}>
              {withCode ? t('auth.code') : t('auth.password')}
            </label>
            <input
              key={field}
              id={`${id}-${field}`}
              type={withCode ? 'text' : 'password'}
              inputMode={withCode ? 'numeric' : undefined}
              autoComplete={withCode ? 'one-time-code' : 'current-password'}
              className={inputClass}
              value={value}
              autoFocus
              aria-invalid={error !== null}
              aria-describedby={error === null ? undefined : `${id}-error`}
              onChange={(event) => {
                setValue(event.target.value);
              }}
            />
            {error !== null && (
              <p id={`${id}-error`} className={errorClass}>
                {error}
              </p>
            )}
          </div>
          {session.user?.two_factor === true && (
            <button
              type="button"
              className="justify-self-start text-sm font-semibold text-accent hover:underline"
              onClick={() => {
                setWithCode(!withCode);
                setValue('');
                setError(null);
              }}
            >
              {withCode ? t('confirm.usePassword') : t('confirm.useCode')}
            </button>
          )}
          <div className="flex gap-2">
            <Button type="submit" variant="primary" disabled={pending || value === ''}>
              {t('common.confirm')}
            </Button>
            <Button
              onClick={() => {
                onDone(false);
              }}
            >
              {t('common.cancel')}
            </Button>
          </div>
        </form>
      </div>
    </div>
  );
}
