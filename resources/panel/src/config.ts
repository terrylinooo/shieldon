import type { LogoState } from './api/types';

/**
 * What the Blade shell hands the panel, as JSON in
 * <script type="application/json" id="shieldon-panel-config">.
 */
export interface PanelConfig {
  basePath: string;
  apiPath: string;
  csrfToken: string | null;
  locale: string;
  /** The app's name, the alt text of a custom logo. */
  appName: string;
  logo: LogoState;
}

export const DEFAULT_LOGO: LogoState = { url: null, custom: false, max_bytes: 262_144 };

function readLogo(raw: unknown): LogoState {
  const value = (typeof raw === 'object' && raw !== null ? raw : {}) as Record<string, unknown>;

  return {
    url: typeof value.url === 'string' && value.url !== '' ? value.url : null,
    custom: value.custom === true,
    max_bytes: typeof value.max_bytes === 'number' && value.max_bytes > 0 ? value.max_bytes : DEFAULT_LOGO.max_bytes,
  };
}

export const CONFIG_ELEMENT_ID = 'shieldon-panel-config';

export function readConfig(doc: Document = document): PanelConfig {
  const text = doc.getElementById(CONFIG_ELEMENT_ID)?.textContent ?? '';
  let raw: unknown;

  try {
    raw = JSON.parse(text);
  } catch {
    raw = null;
  }

  const value = (typeof raw === 'object' && raw !== null ? raw : {}) as Record<string, unknown>;
  const string = (key: string, fallback: string): string => {
    const item = value[key];
    return typeof item === 'string' ? item : fallback;
  };
  const csrf = value.csrfToken;

  return {
    basePath: string('basePath', '/shieldon'),
    apiPath: string('apiPath', '/shieldon/api'),
    csrfToken: typeof csrf === 'string' ? csrf : null,
    locale: string('locale', 'en'),
    appName: string('appName', 'Shieldon'),
    logo: readLogo(value.logo),
  };
}
