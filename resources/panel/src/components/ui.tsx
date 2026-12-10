import type { ButtonHTMLAttributes, ReactNode, Ref } from 'react';
import { ApiError } from '../api/client';
import { useI18n } from '../i18n';

const variants = {
  primary:
    'bg-blue-700 text-white hover:bg-blue-800 disabled:bg-blue-700/60 dark:bg-blue-300 dark:text-slate-950 dark:hover:bg-blue-200',
  secondary:
    'border border-slate-400 bg-white text-slate-900 hover:bg-slate-100 dark:border-slate-500 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800',
  danger: 'bg-red-700 text-white hover:bg-red-800 dark:bg-red-400 dark:text-slate-950 dark:hover:bg-red-300',
} as const;

export function Button({
  variant = 'secondary',
  className = '',
  type = 'button',
  ...props
}: ButtonHTMLAttributes<HTMLButtonElement> & { variant?: keyof typeof variants }) {
  return (
    <button
      type={type}
      className={`inline-flex items-center justify-center gap-1 rounded-md px-3 py-1.5 text-sm font-semibold disabled:cursor-not-allowed ${variants[variant]} ${className}`}
      {...props}
    />
  );
}

export const inputClass =
  'block w-full rounded-md border border-slate-400 bg-white px-3 py-1.5 text-sm text-slate-900 dark:border-slate-500 dark:bg-slate-900 dark:text-slate-100 aria-[invalid=true]:border-red-700 dark:aria-[invalid=true]:border-red-400';

export const labelClass = 'mb-1 block text-sm font-semibold';

export function Card({
  title,
  children,
  className = '',
  headingRef,
}: {
  title?: ReactNode;
  children: ReactNode;
  className?: string;
  /** Makes the heading focusable, so focus can be moved to the card. */
  headingRef?: Ref<HTMLHeadingElement>;
}) {
  return (
    <section
      className={`rounded-lg border border-slate-300 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900 ${className}`}
    >
      {title !== undefined && (
        <h2 ref={headingRef} tabIndex={headingRef === undefined ? undefined : -1} className="mb-3 text-base font-semibold focus:outline-none">
          {title}
        </h2>
      )}
      {children}
    </section>
  );
}

export function Notice({ tone, children }: { tone: 'success' | 'error'; children: ReactNode }) {
  const classes =
    tone === 'success'
      ? 'border-green-700 bg-green-50 text-green-900 dark:border-green-400 dark:bg-green-950 dark:text-green-100'
      : 'border-red-700 bg-red-50 text-red-900 dark:border-red-400 dark:bg-red-950 dark:text-red-100';

  return (
    <div role={tone === 'error' ? 'alert' : 'status'} className={`rounded-md border-l-4 px-3 py-2 text-sm ${classes}`}>
      {children}
    </div>
  );
}

export function Loading() {
  const { t } = useI18n();

  return (
    <p role="status" className="text-sm text-slate-600 dark:text-slate-400">
      {t('common.loading')}
    </p>
  );
}

/**
 * What went wrong with an API call, in words for the reader.
 */
export function useErrorMessage(): (error: unknown) => string {
  const { t } = useI18n();

  return (error) => {
    if (error instanceof ApiError) {
      if (error.status === 401 || error.status === 403) {
        return t('errors.forbidden');
      }

      if (error.status === 419) {
        return t('errors.session');
      }

      return t('errors.generic', { message: error.message });
    }

    return t('errors.generic', { message: error instanceof Error ? error.message : String(error) });
  };
}

export function ErrorNotice({ error, onRetry }: { error: unknown; onRetry?: () => void }) {
  const { t } = useI18n();
  const message = useErrorMessage();

  return (
    <Notice tone="error">
      <p>{message(error)}</p>
      {onRetry !== undefined && (
        <Button className="mt-2" onClick={onRetry}>
          {t('common.retry')}
        </Button>
      )}
    </Notice>
  );
}

export function Pagination({
  page,
  lastPage,
  total,
  onPage,
}: {
  page: number;
  lastPage: number;
  total: number;
  onPage: (page: number) => void;
}) {
  const { t } = useI18n();

  return (
    <nav aria-label={t('common.pagination')} className="mt-3 flex flex-wrap items-center gap-3 text-sm">
      <Button
        onClick={() => {
          onPage(page - 1);
        }}
        disabled={page <= 1}
      >
        {t('common.previous')}
      </Button>
      <span aria-live="polite">
        {t('common.pageOf', { page, last: lastPage })} · {t('common.total', { count: total })}
      </span>
      <Button
        onClick={() => {
          onPage(page + 1);
        }}
        disabled={page >= lastPage}
      >
        {t('common.next')}
      </Button>
    </nav>
  );
}

export function Badge({ children, tone = 'neutral' }: { children: ReactNode; tone?: 'neutral' | 'good' | 'bad' | 'warn' }) {
  const tones = {
    neutral: 'bg-slate-200 text-slate-900 dark:bg-slate-700 dark:text-slate-100',
    good: 'bg-green-100 text-green-900 dark:bg-green-900 dark:text-green-100',
    bad: 'bg-red-100 text-red-900 dark:bg-red-900 dark:text-red-100',
    warn: 'bg-amber-100 text-amber-900 dark:bg-amber-900 dark:text-amber-100',
  };

  return <span className={`inline-block rounded px-2 py-0.5 text-xs font-semibold ${tones[tone]}`}>{children}</span>;
}

export const tableClass = 'w-full border-collapse text-left text-sm';
export const thClass = 'border-b border-slate-300 px-2 py-2 font-semibold dark:border-slate-600';
export const tdClass = 'border-b border-slate-200 px-2 py-2 align-top dark:border-slate-800';
