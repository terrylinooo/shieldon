import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { useApi } from './context';
import type { LogFilters, RuleType } from './types';

export const keys = {
  dashboard: ['dashboard'] as const,
  edge: ['edge'] as const,
  rules: (filters: { type?: RuleType | undefined; ip?: string | undefined; page: number }) => ['rules', filters] as const,
  allRules: ['rules'] as const,
  logs: (filters: LogFilters) => ['logs', filters] as const,
  settings: ['settings'] as const,
};

export function useDashboard() {
  const api = useApi();

  return useQuery({ queryKey: keys.dashboard, queryFn: () => api.dashboard() });
}

export function useEdge() {
  const api = useApi();

  return useQuery({ queryKey: keys.edge, queryFn: () => api.edge() });
}

export function useRules(filters: { type?: RuleType | undefined; ip?: string | undefined; page: number }) {
  const api = useApi();

  return useQuery({
    queryKey: keys.rules(filters),
    queryFn: () => api.rules(filters),
    placeholderData: keepPreviousData,
  });
}

export function useLogs(filters: LogFilters) {
  const api = useApi();

  return useQuery({
    queryKey: keys.logs(filters),
    queryFn: () => api.logs(filters),
    placeholderData: keepPreviousData,
  });
}

export function useSettings() {
  const api = useApi();

  return useQuery({ queryKey: keys.settings, queryFn: () => api.settings() });
}
