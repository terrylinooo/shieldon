import { useMutation } from '@tanstack/react-query';
import { useEffect, useId, useState, type ChangeEvent } from 'react';
import { ApiError } from '../api/client';
import { useApi } from '../api/context';
import type { LogoState } from '../api/types';
import { useBrand } from '../brand';
import { useI18n } from '../i18n';
import { LogoImage, ShieldonMark } from './Logo';
import { Badge, Button, Card, errorClass, hintClass, labelClass, Notice, useErrorMessage } from './ui';

const ACCEPT = 'image/png,image/jpeg,image/webp,image/svg+xml,.png,.jpg,.jpeg,.webp,.svg';

/**
 * The Settings screen's logo card: pick an image, see it as it will look,
 * then save it, or go back to the default logo. It saves on its own,
 * apart from the settings form below it.
 */
export function LogoSettings() {
  const { t } = useI18n();
  const api = useApi();
  const errorMessage = useErrorMessage();
  const { appName, logo, setLogo } = useBrand();
  const id = useId();
  // A new key empties the file input, which cannot be set from code.
  const [inputKey, setInputKey] = useState(0);
  const [file, setFile] = useState<File | null>(null);
  const [preview, setPreview] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [message, setMessage] = useState<{ tone: 'success' | 'error'; text: string } | null>(null);
  const maxKb = Math.floor(logo.max_bytes / 1024);

  // The preview is a blob: URL of the chosen file; let it go when another
  // file is chosen or the card goes away.
  useEffect(
    () => () => {
      if (preview !== null) URL.revokeObjectURL(preview);
    },
    [preview],
  );

  const clear = () => {
    setFile(null);
    setPreview(null);
    setInputKey((key) => key + 1);
  };

  const done = (result: LogoState, text: string) => {
    setLogo(result);
    clear();
    setError(null);
    setMessage({ tone: 'success', text });
  };

  const failed = (reason: unknown) => {
    if (reason instanceof ApiError && reason.status === 422) {
      setError(reason.field('logo') ?? reason.message);
      setMessage(null);
    } else {
      setMessage({ tone: 'error', text: errorMessage(reason) });
    }
  };

  const upload = useMutation({
    mutationFn: (chosen: File) => api.uploadLogo(chosen),
    onSuccess: (result) => {
      done(result, t('logo.saved'));
    },
    onError: failed,
  });

  const remove = useMutation({
    mutationFn: () => api.removeLogo(),
    onSuccess: (result) => {
      done(result, t('logo.removed'));
    },
    onError: failed,
  });

  const choose = (event: ChangeEvent<HTMLInputElement>) => {
    // A file input always has a list of files, empty when the choice was cancelled.
    const chosen: File | undefined = (event.target.files as FileList)[0];

    setMessage(null);
    setError(null);
    setFile(null);
    setPreview(null);

    if (chosen === undefined) return;

    // The server checks again, by content; this only spares uploading a
    // file it would refuse for its size.
    if (chosen.size > logo.max_bytes) {
      setError(t('logo.tooLarge', { max: maxKb }));
      return;
    }

    setFile(chosen);
    setPreview(URL.createObjectURL(chosen));
  };

  const busy = upload.isPending || remove.isPending;
  const shown = preview ?? logo.url;
  let source: string;

  if (preview !== null) source = t('logo.preview');
  else if (logo.custom) source = t('logo.uploaded');
  else if (logo.url !== null) source = t('logo.configured');
  else source = t('logo.shieldon');

  return (
    <Card title={t('logo.title')} intro={t('logo.intro')} className="mb-5">
      <div className="mb-5 empty:mb-0" aria-live="polite">
        {message !== null && <Notice tone={message.tone}>{message.text}</Notice>}
      </div>
      <div className="grid gap-6 lg:grid-cols-[minmax(0,18rem)_minmax(0,1fr)] lg:items-start">
        <figure className="min-w-0">
          <div className="flex h-24 items-center rounded-xl border border-line bg-canvas px-5">
            {shown === null ? (
              <span className="flex min-w-0 items-center gap-3">
                <ShieldonMark />
                <span className="truncate text-xl font-bold tracking-tight text-ink">{t('app.title')}</span>
              </span>
            ) : (
              <LogoImage src={shown} alt={appName} className="max-w-full" />
            )}
          </div>
          <figcaption className="mt-2 flex flex-wrap items-center gap-2 text-xs text-muted">
            {preview === null && <span>{t('logo.current')}</span>}
            <Badge tone={preview === null ? 'neutral' : 'warn'}>{source}</Badge>
          </figcaption>
        </figure>
        <div className="min-w-0">
          <label htmlFor={id} className={labelClass}>
            {t('logo.file')}
          </label>
          <input
            key={inputKey}
            id={id}
            type="file"
            accept={ACCEPT}
            disabled={busy}
            aria-invalid={error !== null}
            aria-describedby={`${id}-hint${error === null ? '' : ` ${id}-error`}`}
            className="block w-full min-w-0 cursor-pointer rounded-lg border border-field bg-surface text-sm text-muted file:mr-3 file:cursor-pointer file:border-0 file:border-r file:border-line file:bg-subtle file:px-4 file:py-2.5 file:text-sm file:font-semibold file:text-ink hover:file:bg-hover disabled:cursor-not-allowed aria-[invalid=true]:border-bad"
            onChange={choose}
          />
          <p id={`${id}-hint`} className={hintClass}>
            {t('logo.hint', { max: maxKb })}
          </p>
          {error !== null && (
            <p id={`${id}-error`} className={errorClass}>
              {error}
            </p>
          )}
          <div className="mt-4 flex flex-wrap items-center gap-2">
            <Button
              variant="primary"
              disabled={file === null || busy}
              onClick={() => {
                // Enabled only with a file chosen.
                upload.mutate(file as File);
              }}
            >
              {t('logo.upload')}
            </Button>
            {file !== null && (
              <Button disabled={busy} onClick={clear}>
                {t('logo.cancel')}
              </Button>
            )}
            {logo.custom && (
              <Button
                disabled={busy}
                className="sm:ml-auto"
                onClick={() => {
                  setMessage(null);
                  remove.mutate();
                }}
              >
                {t('logo.remove')}
              </Button>
            )}
          </div>
        </div>
      </div>
    </Card>
  );
}
