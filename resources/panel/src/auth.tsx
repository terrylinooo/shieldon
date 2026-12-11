import { useQuery, useQueryClient } from '@tanstack/react-query';
import { createContext, useCallback, useContext, useEffect, useMemo, type ReactNode } from 'react';
import { useApi } from './api/context';
import { keys } from './api/queries';
import type { Session } from './api/types';
import { ErrorNotice, Loading } from './components/ui';

export interface Auth {
  session: Session;
  /** Whether the person signed in holds a permission ("rules:create"); the server checks it again. */
  can: (permission: string) => boolean;
  /** Put in place the session a sign-in or sign-out answered with. */
  replace: (session: Session) => void;
}

const AuthContext = createContext<Auth | null>(null);

/**
 * Asks the server who is signed in, and keeps asking whenever the API
 * answers 401. Signing out drops every answer kept for the last person.
 */
export function AuthProvider({ children }: { children: ReactNode }) {
  const api = useApi();
  const queries = useQueryClient();
  const query = useQuery({ queryKey: keys.session, queryFn: () => api.session(), staleTime: Infinity });

  useEffect(() => {
    api.whenSignedOut(() => {
      void queries.invalidateQueries({ queryKey: keys.session });
    });

    return () => {
      api.whenSignedOut(null);
    };
  }, [api, queries]);

  const replace = useCallback(
    (next: Session) => {
      api.setCsrfToken(next.csrf_token);

      if (next.state !== 'signed_in') {
        queries.removeQueries({ predicate: (cached) => cached.queryKey[0] !== keys.session[0] });
      }

      queries.setQueryData(keys.session, next);
    },
    [api, queries],
  );

  const session = query.data;
  const auth = useMemo(
    () =>
      session === undefined
        ? null
        : {
            session,
            can: (permission: string) => session.state === 'signed_in' && session.permissions.includes(permission),
            replace,
          },
    [session, replace],
  );

  if (auth === null) {
    return (
      <div className="mx-auto max-w-xl p-6" aria-busy={!query.isError}>
        {query.isError ? (
          <ErrorNotice
            error={query.error}
            onRetry={() => {
              void query.refetch();
            }}
          />
        ) : (
          <Loading />
        )}
      </div>
    );
  }

  return <AuthContext.Provider value={auth}>{children}</AuthContext.Provider>;
}

export function useAuth(): Auth {
  const auth = useContext(AuthContext);

  if (auth === null) {
    throw new Error('useAuth() needs an <AuthProvider>.');
  }

  return auth;
}

/** Whether the person signed in holds a permission. */
export function useCan(): (permission: string) => boolean {
  return useAuth().can;
}
