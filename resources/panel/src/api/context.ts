import { createContext, useContext } from 'react';
import type { ApiClient } from './client';

export const ApiContext = createContext<ApiClient | null>(null);

export function useApi(): ApiClient {
  const client = useContext(ApiContext);

  if (client === null) {
    throw new Error('useApi() needs an <ApiContext.Provider>.');
  }

  return client;
}
