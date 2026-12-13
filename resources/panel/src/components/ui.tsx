import { Fragment, type ButtonHTMLAttributes, type ReactNode, type Ref } from 'react';
import { ApiError } from '../api/client';
import { useI18n } from '../i18n';
import { Glyph, type IconName } from './icons';

const variants = {
  primary: 'border-transparent bg-brand text-white shadow-sm hover:brightness-95 disabled:opacity-60',
  secondary: 'border-field/70 bg-surface text-ink hover:bg-hover disabled:opacity-60',
  danger: 'border-transparent bg-bad text-white hover:brightness-95 disabled:opacity-60',
} as const;

export function Button({
  variant = 'secondary',
  small = false,
  className = '',
  type = 'button',
  ...props
}: ButtonHTMLAttributes<HTMLButtonElement> & { variant?: keyof typeof variants; small?: boolean; ref?: Ref<HTMLButtonElement> }) {
  return (
    <button
      type={type}
      className={`inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-lg border font-semibold transition disabled:cursor-not-allowed ${
        small ? 'min-h-8 px-2.5 py-1 text-xs' : 'min-h-10 px-4 py-2 text-sm'
      } ${variants[variant]} ${className}`}
      {...props}
    />
  );
}

export const inputClass =
  'block min-h-10 w-full min-w-0 rounded-lg border border-field bg-surface px-3 py-2 [&:is(select)]:pe-9 text-sm text-ink placeholder:text-muted disabled:cursor-not-allowed disabled:bg-subtle disabled:text-muted [&:read-only:not(select)]:bg-subtle aria-[invalid=true]:border-bad';

export const labelClass = 'mb-1.5 block text-sm font-semibold text-ink';

export const hintClass = 'mt-1.5 text-xs text-muted';

export const errorClass = 'mt-1.5 text-sm font-medium text-bad';

/** The white, rounded card every page is built from. */
export const cardClass = 'min-w-0 rounded-2xl border border-line bg-surface shadow-card';

export function Card({
  title,
  intro,
  action,
  children,
  className = '',
  flush = false,
  headingRef,
}: {
  title: ReactNode;
  /** A line under the title. */
  intro?: ReactNode;
  /** A link or button at the right of the title. */
  action?: ReactNode;
  children: ReactNode;
  className?: string;
  /** No padding around the content, for a table that runs edge to edge. */
  flush?: boolean;
  /** Makes the heading focusable, so focus can be moved to the card. */
  headingRef?: Ref<HTMLHeadingElement>;
}) {
  return (
    <section className={`${cardClass} ${flush ? '' : 'p-5 sm:p-6'} ${className}`}>
      <div className={`flex items-start justify-between gap-3 ${flush ? 'px-5 pt-5 pb-4 sm:px-6' : 'mb-4'}`}>
        <div className="min-w-0">
          <h2
            ref={headingRef}
            tabIndex={headingRef === undefined ? undefined : -1}
            className="text-lg font-semibold tracking-tight text-ink focus:outline-none"
          >
            {title}
          </h2>
          {intro !== undefined && <p className="mt-1 text-sm text-muted">{intro}</p>}
        </div>
        {action}
      </div>
      {children}
    </section>
  );
}

export function Notice({ tone, children }: { tone: 'success' | 'error'; children: ReactNode }) {
  const success = tone === 'success';

  return (
    <div
      role={success ? 'status' : 'alert'}
      className={`flex items-start gap-3 rounded-xl border px-4 py-3 text-sm shadow-card ${
        success ? 'border-good/25 bg-good-soft text-good' : 'border-bad/25 bg-bad-soft text-bad'
      }`}
    >
      <Glyph name={success ? 'check' : 'alert'} className="mt-px size-5" />
      <div className="min-w-0 flex-1 font-medium">{children}</div>
    </div>
  );
}

export function Loading() {
  const { t } = useI18n();

  return (
    <p role="status" className="flex items-center gap-3 py-6 text-sm text-muted">
      <span aria-hidden="true" className="size-4 animate-spin rounded-full border-2 border-line border-t-accent" />
      {t('common.loading')}
    </p>
  );
}

/** What a list shows when it has nothing to show. */
export function Empty({ icon = 'empty', children }: { icon?: IconName; children: ReactNode }) {
  return (
    <div className="flex flex-col items-center gap-3 px-4 py-10 text-center">
      <span className="grid size-11 place-items-center rounded-xl bg-accent-soft text-accent-ink">
        <Glyph name={icon} />
      </span>
      <p className="text-sm font-semibold text-ink">{children}</p>
    </div>
  );
}

/**
 * What went wrong with an API call, in words for the reader.
 */
export function useErrorMessage(): (error: unknown) => string {
  const { t } = useI18n();

  return (error) => {
    if (error instanceof ApiError) {
      if (error.status === 401) {
        return t('errors.signedOut');
      }

      if (error.status === 403) {
        return t('errors.forbidden');
      }

      if (error.status === 423) {
        return t('errors.confirm');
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
    <nav
      aria-label={t('common.pagination')}
      className="flex flex-wrap items-center justify-between gap-3 border-t border-line px-5 py-3.5 text-sm text-muted sm:px-6"
    >
      <span aria-live="polite">
        {t('common.pageOf', { page, last: lastPage })} · {t('common.total', { count: total })}
      </span>
      <span className="flex gap-2">
        <Button
          onClick={() => {
            onPage(page - 1);
          }}
          disabled={page <= 1}
        >
          {t('common.previous')}
        </Button>
        <Button
          onClick={() => {
            onPage(page + 1);
          }}
          disabled={page >= lastPage}
        >
          {t('common.next')}
        </Button>
      </span>
    </nav>
  );
}

export type Tone = 'neutral' | 'good' | 'bad' | 'warn' | 'info';

export const toneClass: Record<Tone, string> = {
  neutral: 'bg-subtle text-muted ring-1 ring-line ring-inset',
  good: 'bg-good-soft text-good',
  bad: 'bg-bad-soft text-bad',
  warn: 'bg-warn-soft text-warn',
  info: 'bg-info-soft text-info',
};

export function Badge({ children, tone = 'neutral' }: { children: ReactNode; tone?: Tone }) {
  return (
    <span
      className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold ${toneClass[tone]}`}
    >
      {tone !== 'neutral' && <span aria-hidden="true" className="size-1.5 rounded-full bg-current" />}
      {children}
    </span>
  );
}

export const tableClass = 'w-full border-collapse text-start text-sm';
export const thClass =
  'whitespace-nowrap border-y border-line bg-subtle px-3 py-2.5 text-xs font-semibold uppercase tracking-wide text-muted first:ps-5 last:pe-5 sm:first:ps-6 sm:last:pe-6';
export const tdClass = 'border-b border-line px-3 py-3 align-top text-ink first:ps-5 last:pe-5 sm:first:ps-6 sm:last:pe-6';
export const rowClass = 'transition-colors hover:bg-hover/60 [&:last-child>*]:border-b-0';

/**
 * A URL path that wraps only after its slashes, so a narrow column breaks
 * /checkout/paypal between segments rather than inside a word. A segment
 * too long for the column still wraps (the cell sets wrap-break-word).
 */
export function PathText({ path }: { path: string }) {
  const parts = path.split('/');

  return parts.map((part, index) => (
    <Fragment key={index}>
      {part}
      {index < parts.length - 1 && '/'}
      {/* Not after a leading slash, which would leave it alone on a line. */}
      {index > 0 && index < parts.length - 1 && <wbr />}
    </Fragment>
  ));
}

/**
 * Asks before a change that removes something: the question, any choice
 * that goes with it, and Confirm / Cancel. Confirm takes focus.
 */
export function Confirm({
  label,
  children,
  pending,
  onConfirm,
  onCancel,
}: {
  label: string;
  children: ReactNode;
  pending: boolean;
  onConfirm: () => void;
  onCancel: () => void;
}) {
  const { t } = useI18n();

  return (
    <div role="group" aria-label={label} className="flex flex-wrap items-center gap-3 rounded-xl bg-bad-soft px-4 py-3 text-sm text-bad">
      <div className="min-w-0 flex-1 font-medium">{children}</div>
      <span className="flex gap-2">
        <Button small variant="danger" autoFocus disabled={pending} onClick={onConfirm}>
          {t('common.confirm')}
        </Button>
        <Button small onClick={onCancel}>
          {t('common.cancel')}
        </Button>
      </span>
    </div>
  );
}

/** A link styled as the panel's links. */
export const linkClass = 'font-semibold text-accent hover:underline';
