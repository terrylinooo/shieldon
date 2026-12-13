import { useEffect, useId, useRef, useState, type KeyboardEvent, type ReactNode } from 'react';
import { Link } from 'react-router';
import { useApi } from '../api/context';
import { useAuth } from '../auth';
import { LANGUAGES, useI18n } from '../i18n';
import { Glyph, type IconName } from './icons';

/** Up to two letters for the avatar: the first of the first two words, or the first of a single one. */
export function initials(name: string): string {
  const words = name.trim().split(/\s+/).slice(0, 2);

  return words.map((word) => Array.from(word).slice(0, 1).join('')).join('').toUpperCase() || '?';
}

const itemClass =
  'flex w-full items-center gap-3 rounded-lg px-3 py-2 text-start text-sm font-medium text-ink outline-none hover:bg-hover focus-visible:bg-hover focus-visible:ring-2 focus-visible:ring-accent/40';

function ItemContent({ icon, children }: { icon: IconName | null; children: ReactNode }) {
  return (
    <>
      {icon === null ? <span aria-hidden="true" className="size-4 shrink-0" /> : <Glyph name={icon} className="size-4 shrink-0 text-muted" />}
      <span className="min-w-0 flex-1 truncate">{children}</span>
    </>
  );
}

/**
 * The signed-in account at the foot of the side column, and its menu:
 * Account, API keys, the language and Sign out. Built as a menu button:
 * Enter, Space or an arrow key opens it, the arrow keys, Home and End
 * move through it, Escape closes it and gives focus back to the button,
 * and a click outside closes it.
 *
 * The language is one item that names the language in use and opens the
 * languages in a submenu beside it: a click, Enter, Space or the arrow
 * pointing at it (right, or left when the page reads right to left) opens
 * it on the language in use, and Escape or the opposite arrow closes it
 * and gives focus back to the item.
 *
 * In gate mode it names the app's user and offers only the language: the
 * account, its password and second factor are the app's, and so is
 * signing out (the app's session is not the panel's to end).
 */
export function AccountMenu() {
  const { t, locale, dir, setLocale } = useI18n();
  // The key that opens the submenu points at it: right, or left right to left.
  const [inward, outward] = dir === 'rtl' ? ['ArrowLeft', 'ArrowRight'] : ['ArrowRight', 'ArrowLeft'];
  const { session, can, replace } = useAuth();
  const api = useApi();
  const [open, setOpen] = useState(false);
  const [languagesOpen, setLanguagesOpen] = useState(false);
  const button = useRef<HTMLButtonElement>(null);
  const menu = useRef<HTMLDivElement>(null);
  const languageItem = useRef<HTMLButtonElement>(null);
  const languages = useRef<HTMLDivElement>(null);
  const focusOnOpen = useRef<'first' | 'last'>('first');
  const id = useId();
  const user = session.user;
  const name = user?.name ?? session.app_user?.name ?? t('accountMenu.appUser');
  const detail = user === null ? (session.app_user?.detail ?? t('accountMenu.viaApp')) : t(`role.${user.role}`);

  // The locale is always one of them.
  const current = LANGUAGES.find((language) => language.locale === locale) as (typeof LANGUAGES)[number];

  // Only called while the menu is open: its own items, not the submenu's.
  const items = () =>
    Array.from((menu.current as HTMLDivElement).querySelectorAll<HTMLElement>('[role^="menuitem"]')).filter(
      (item) => item.closest('[role="menu"]') === menu.current,
    );

  const languageItems = () => Array.from((languages.current as HTMLDivElement).querySelectorAll<HTMLElement>('[role="menuitemradio"]'));

  const close = (refocus: boolean) => {
    setOpen(false);

    if (refocus) {
      button.current?.focus();
    }
  };

  const openWith = (focus: 'first' | 'last') => {
    focusOnOpen.current = focus;
    setLanguagesOpen(false);
    setOpen(true);
  };

  const closeLanguages = () => {
    setLanguagesOpen(false);
    languageItem.current?.focus();
  };

  useEffect(() => {
    if (!open) {
      return;
    }

    const all = items();
    (focusOnOpen.current === 'first' ? all[0] : all[all.length - 1])?.focus();

    const outside = (event: MouseEvent) => {
      const target = event.target as Node;

      if (!menu.current?.contains(target) && !button.current?.contains(target)) {
        setOpen(false);
      }
    };
    document.addEventListener('mousedown', outside);

    return () => {
      document.removeEventListener('mousedown', outside);
    };
  }, [open]);

  useEffect(() => {
    if (languagesOpen) {
      languageItems().find((item) => item.getAttribute('aria-checked') === 'true')?.focus();
    }
  }, [languagesOpen]);

  const onButtonKey = (event: KeyboardEvent<HTMLButtonElement>) => {
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      event.preventDefault();
      openWith(event.key === 'ArrowDown' ? 'first' : 'last');
    }
  };

  const onMenuKey = (event: KeyboardEvent<HTMLDivElement>) => {
    const all = items();
    const index = all.indexOf(document.activeElement as HTMLElement);
    const move = (to: number) => {
      event.preventDefault();
      all[(to + all.length) % all.length]?.focus();
    };

    if (event.key === inward && document.activeElement === languageItem.current) {
      event.preventDefault();
      setLanguagesOpen(true);
      return;
    }

    switch (event.key) {
      case 'ArrowDown':
        move(index + 1);
        break;
      case 'ArrowUp':
        move(index - 1);
        break;
      case 'Home':
        move(0);
        break;
      case 'End':
        move(all.length - 1);
        break;
      case 'Escape':
        event.preventDefault();
        close(true);
        break;
      case 'Tab':
        setOpen(false);
        break;
      case ' ':
        // A link answers Enter only; Space chooses it too, as in any menu.
        if (document.activeElement instanceof HTMLAnchorElement) {
          event.preventDefault();
          document.activeElement.click();
        }
        break;
    }
  };

  // The submenu's own keys stay in it; Tab goes on to the menu, which closes.
  const onLanguagesKey = (event: KeyboardEvent<HTMLDivElement>) => {
    const all = languageItems();
    const index = all.indexOf(document.activeElement as HTMLElement);
    const move = (to: number) => {
      all[(to + all.length) % all.length]?.focus();
    };

    switch (event.key) {
      case 'ArrowDown':
        move(index + 1);
        break;
      case 'ArrowUp':
        move(index - 1);
        break;
      case 'Home':
        move(0);
        break;
      case 'End':
        move(all.length - 1);
        break;
      case outward:
      case 'Escape':
        closeLanguages();
        break;
      default:
        return;
    }

    event.preventDefault();
    event.stopPropagation();
  };

  return (
    <div className="relative">
      <button
        ref={button}
        type="button"
        id={`${id}-button`}
        aria-haspopup="menu"
        aria-expanded={open}
        aria-controls={open ? `${id}-menu` : undefined}
        aria-label={t('accountMenu.label', { name })}
        onClick={() => {
          if (open) {
            close(false);
          } else {
            openWith('first');
          }
        }}
        onKeyDown={onButtonKey}
        className={`flex w-full items-center gap-3 rounded-xl px-2.5 py-2 text-start transition-colors hover:bg-hover focus:outline-none focus-visible:ring-2 focus-visible:ring-accent/40 ${open ? 'bg-hover' : ''}`}
      >
        <span aria-hidden="true" className="grid size-9 shrink-0 place-items-center rounded-full bg-accent-soft text-sm font-bold text-accent-ink">
          {initials(name)}
        </span>
        <span className="grid min-w-0 flex-1">
          <span className="truncate text-sm font-semibold text-ink">{name}</span>
          <span className="truncate text-xs text-muted">{detail}</span>
        </span>
        <Glyph name="chevrons" className="size-4 shrink-0 text-muted" />
      </button>
      {open && (
        <div
          ref={menu}
          id={`${id}-menu`}
          role="menu"
          aria-labelledby={`${id}-button`}
          onKeyDown={onMenuKey}
          // Above the button where the column is pinned; below it on a small
          // screen, where the column heads the page and there is no room above.
          className="absolute inset-x-0 top-full z-30 mt-2 rounded-xl border border-line bg-surface p-1.5 shadow-card md:top-auto md:bottom-full md:mt-0 md:mb-2"
        >
          <div className="px-3 pt-1.5 pb-2">
            <p className="truncate text-sm font-semibold text-ink">{name}</p>
            <p className="truncate text-xs text-muted">{user === null ? detail : `@${user.username}`}</p>
          </div>
          <div role="separator" className="my-1 border-t border-line" />
          {user !== null && (
            <Link role="menuitem" tabIndex={-1} to="/account" className={itemClass} onClick={() => { close(false); }}>
              <ItemContent icon="account">{t('nav.account')}</ItemContent>
            </Link>
          )}
          {user !== null && can('api_keys:view') && (
            <Link role="menuitem" tabIndex={-1} to="/api-keys" className={itemClass} onClick={() => { close(false); }}>
              <ItemContent icon="key">{t('nav.apiKeys')}</ItemContent>
            </Link>
          )}
          <div className="relative">
            <button
              ref={languageItem}
              type="button"
              role="menuitem"
              tabIndex={-1}
              id={`${id}-language`}
              aria-haspopup="menu"
              aria-expanded={languagesOpen}
              aria-controls={languagesOpen ? `${id}-languages` : undefined}
              className={`${itemClass} ${languagesOpen ? 'bg-hover' : ''}`}
              onClick={() => {
                if (languagesOpen) {
                  closeLanguages();
                } else {
                  setLanguagesOpen(true);
                }
              }}
            >
              <ItemContent icon="language">{t('accountMenu.language')}</ItemContent>
              <span lang={current.lang} dir={current.dir} className="shrink-0 text-xs text-muted">
                {current.name}
              </span>
              <Glyph name="chevron" className="size-4 shrink-0 text-muted" />
            </button>
            {languagesOpen && (
              <div
                ref={languages}
                id={`${id}-languages`}
                role="menu"
                aria-labelledby={`${id}-language`}
                onKeyDown={onLanguagesKey}
                // Beside the item where the column is pinned; over the items
                // below it on a small screen, where there is no room beside.
                className="absolute end-0 top-full z-40 mt-1 max-h-[min(32rem,70vh)] w-52 overflow-y-auto rounded-xl border border-line bg-surface p-1.5 shadow-card md:top-auto md:end-auto md:bottom-0 md:start-full md:mt-0 md:ms-3"
              >
                {LANGUAGES.map((language) => (
                  <button
                    key={language.locale}
                    type="button"
                    role="menuitemradio"
                    tabIndex={-1}
                    aria-checked={language.locale === locale}
                    lang={language.lang}
                    className={itemClass}
                    onClick={() => {
                      setLocale(language.locale);
                      close(true);
                    }}
                  >
                    <ItemContent icon={language.locale === locale ? 'check' : null}>
                      <bdi>{language.name}</bdi>
                    </ItemContent>
                  </button>
                ))}
              </div>
            )}
          </div>
          {user !== null && (
            <>
              <div role="separator" className="my-1 border-t border-line" />
              <button
                type="button"
                role="menuitem"
                tabIndex={-1}
                className={itemClass}
                onClick={() => {
                  setOpen(false);
                  void api.logout().then(replace);
                }}
              >
                <ItemContent icon="logout">{t('auth.signOut')}</ItemContent>
              </button>
            </>
          )}
        </div>
      )}
    </div>
  );
}
