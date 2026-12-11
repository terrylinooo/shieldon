import { useId, useState, type SyntheticEvent } from 'react';
import { ApiError } from '../api/client';
import { useApi } from '../api/context';
import type { TwoFactorSecret } from '../api/types';
import { useI18n } from '../i18n';
import { QrCode } from './QrCode';
import { Button, errorClass, hintClass, inputClass, labelClass, Notice, useErrorMessage } from './ui';

/**
 * The recovery codes, shown once: each stands in for the app one time.
 */
export function RecoveryCodes({ codes, onDone }: { codes: string[]; onDone: () => void }) {
  const { t } = useI18n();

  return (
    <div className="grid gap-4">
      <Notice tone="success">{t('twoFactor.codesSaved')}</Notice>
      <p className="text-sm text-muted">{t('twoFactor.codesIntro')}</p>
      <ul aria-label={t('twoFactor.codes')} className="grid grid-cols-2 gap-2 rounded-xl bg-subtle p-4 font-mono text-sm text-ink">
        {codes.map((code) => (
          <li key={code}>{code}</li>
        ))}
      </ul>
      <Button variant="primary" className="justify-self-start" onClick={onDone}>
        {t('twoFactor.codesDone')}
      </Button>
    </div>
  );
}

/**
 * Setting up two-factor authentication: a new secret as a QR code (and in
 * text, for typing in), a code from the app to turn it on, then the
 * recovery codes. The secret and its URI live only in this component.
 */
export function TwoFactorSetup({ onDone, onCancel }: { onDone: () => void; onCancel?: () => void }) {
  const { t } = useI18n();
  const api = useApi();
  const errorMessage = useErrorMessage();
  const id = useId();
  const [secret, setSecret] = useState<TwoFactorSecret | null>(null);
  const [codes, setCodes] = useState<string[] | null>(null);
  const [code, setCode] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [pending, setPending] = useState(false);

  const fail = (failure: unknown, field: string) => {
    setPending(false);
    setError(failure instanceof ApiError && failure.field(field) !== undefined ? (failure.field(field) as string) : errorMessage(failure));
  };

  const begin = () => {
    setPending(true);
    setError(null);
    api
      .beginTwoFactor()
      .then((begun) => {
        setPending(false);
        setSecret(begun);
      })
      .catch((failure: unknown) => {
        fail(failure, 'two_factor');
      });
  };

  const confirm = (event: SyntheticEvent) => {
    event.preventDefault();
    setPending(true);
    setError(null);
    api
      .confirmTwoFactor(code)
      .then((confirmed) => {
        setSecret(null);
        setCodes(confirmed.recovery_codes);
      })
      .catch((failure: unknown) => {
        setCode('');
        fail(failure, 'code');
      });
  };

  if (codes !== null) {
    return <RecoveryCodes codes={codes} onDone={onDone} />;
  }

  if (secret === null) {
    return (
      <div className="grid gap-4">
        <p className="text-sm text-muted">{t('twoFactor.startIntro')}</p>
        {error !== null && <Notice tone="error">{error}</Notice>}
        <div className="flex flex-wrap gap-2">
          <Button variant="primary" disabled={pending} onClick={begin}>
            {t('twoFactor.start')}
          </Button>
          {onCancel !== undefined && <Button onClick={onCancel}>{t('common.cancel')}</Button>}
        </div>
      </div>
    );
  }

  return (
    <form onSubmit={confirm} noValidate className="grid gap-5">
      <ol className="grid list-decimal gap-1.5 pl-5 text-sm text-muted">
        <li>{t('twoFactor.stepScan')}</li>
        <li>{t('twoFactor.stepCode')}</li>
      </ol>
      <div className="flex flex-wrap items-center gap-5">
        <QrCode text={secret.uri} label={t('twoFactor.qr')} />
        <div className="min-w-0 flex-1">
          <p className="text-sm font-semibold text-ink">{t('twoFactor.manual')}</p>
          <p className="mt-1 break-all font-mono text-sm tracking-wider text-ink">{secret.secret.replace(/(.{4})/g, '$1 ').trim()}</p>
        </div>
      </div>
      <div className="max-w-xs">
        <label htmlFor={`${id}-code`} className={labelClass}>
          {t('auth.code')}
        </label>
        <input
          id={`${id}-code`}
          className={`${inputClass} font-mono tracking-widest`}
          value={code}
          inputMode="numeric"
          autoComplete="one-time-code"
          aria-invalid={error !== null}
          aria-describedby={error === null ? `${id}-hint` : `${id}-hint ${id}-error`}
          onChange={(event) => {
            setCode(event.target.value);
          }}
        />
        <p id={`${id}-hint`} className={hintClass}>
          {t('twoFactor.codeHint')}
        </p>
        {error !== null && (
          <p id={`${id}-error`} className={errorClass}>
            {error}
          </p>
        )}
      </div>
      <div className="flex flex-wrap gap-2">
        <Button type="submit" variant="primary" disabled={pending || code === ''}>
          {t('twoFactor.turnOn')}
        </Button>
        {onCancel !== undefined && <Button onClick={onCancel}>{t('common.cancel')}</Button>}
      </div>
    </form>
  );
}
