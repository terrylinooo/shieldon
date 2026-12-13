import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { useI18n } from '../i18n';
import { useApi } from './context';
import type { AuditFilters, BlocklistView, LogFilters, RuleType } from './types';

export const keys = {
  session: ['session'] as const,
  account: ['account'] as const,
  users: ['users'] as const,
  apiKeys: ['api-keys'] as const,
  approvals: (filters: { status: 'pending' | 'all'; page: number }) => ['approvals', filters] as const,
  allApprovals: ['approvals'] as const,
  dashboard: ['dashboard'] as const,
  edge: ['edge'] as const,
  rules: (filters: { type?: RuleType | undefined; ip?: string | undefined; page: number }) => ['rules', filters] as const,
  allRules: ['rules'] as const,
  logs: (filters: LogFilters) => ['logs', filters] as const,
  audit: (filters: AuditFilters) => ['audit', filters] as const,
  settings: ['settings'] as const,
  pipeline: ['pipeline'] as const,
  probes: ['probes'] as const,
  system: ['system'] as const,
  apiDocs: ['api-docs'] as const,
  openApi: ['openapi'] as const,
  blocklist: (provider: string, filters: { view: BlocklistView; search?: string | undefined; page: number }) =>
    ['edge-blocklist', provider, filters] as const,
  allBlocklists: ['edge-blocklist'] as const,
  edgeRanges: ['edge-ranges'] as const,
  edgeRangeList: (edge: string, filters: { search?: string | undefined; page: number }) => ['edge-ranges', edge, filters] as const,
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

export function useAudit(filters: AuditFilters) {
  const api = useApi();

  return useQuery({
    queryKey: keys.audit(filters),
    queryFn: () => api.audit(filters),
    placeholderData: keepPreviousData,
  });
}

export function useSettings() {
  const api = useApi();

  return useQuery({ queryKey: keys.settings, queryFn: () => api.settings() });
}

export function usePipeline() {
  const api = useApi();

  return useQuery({ queryKey: keys.pipeline, queryFn: () => api.pipeline() });
}

export function useSystem() {
  const api = useApi();

  return useQuery({ queryKey: keys.system, queryFn: () => api.system() });
}

export function useBlocklist(provider: string, filters: { view: BlocklistView; search?: string | undefined; page: number }) {
  const api = useApi();

  return useQuery({
    queryKey: keys.blocklist(provider, filters),
    queryFn: () => api.edgeBlocklist(provider, filters),
    placeholderData: keepPreviousData,
  });
}

export function useEdgeRanges() {
  const api = useApi();

  return useQuery({ queryKey: keys.edgeRanges, queryFn: () => api.edgeRanges() });
}

export function useEdgeRangeList(edge: string, filters: { search?: string | undefined; page: number }) {
  const api = useApi();

  return useQuery({
    queryKey: keys.edgeRangeList(edge, filters),
    queryFn: () => api.edgeRangeList(edge, filters),
    placeholderData: keepPreviousData,
  });
}

export function useAccount() {
  const api = useApi();

  return useQuery({ queryKey: keys.account, queryFn: () => api.account() });
}

export function useUsers() {
  const api = useApi();

  return useQuery({ queryKey: keys.users, queryFn: () => api.users() });
}

export function useApiKeys() {
  const api = useApi();

  return useQuery({ queryKey: keys.apiKeys, queryFn: () => api.apiKeys() });
}

export function useApprovals(filters: { status: 'pending' | 'all'; page: number }) {
  const api = useApi();

  return useQuery({
    queryKey: keys.approvals(filters),
    queryFn: () => api.approvals(filters),
    placeholderData: keepPreviousData,
  });
}

/** In the panel's language: the server translates the docs' prose. */
export function useApiDocs() {
  const api = useApi();
  const { locale } = useI18n();

  return useQuery({ queryKey: [...keys.apiDocs, locale], queryFn: () => api.apiDocs(locale) });
}

export function useOpenApi() {
  const api = useApi();
  const { locale } = useI18n();

  return useQuery({ queryKey: [...keys.openApi, locale], queryFn: () => api.openApi(locale), staleTime: Infinity });
}
