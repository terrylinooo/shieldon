import { createContext, useContext, useMemo, useState, type ReactNode } from 'react';
import type { LogoState } from './api/types';

export interface Brand {
  /** The app's name, the alt text of a custom logo. */
  appName: string;
  logo: LogoState;
  /** After an upload or a removal, so the top left changes at once. */
  setLogo: (logo: LogoState) => void;
}

const BrandContext = createContext<Brand | null>(null);

export function BrandProvider({ appName, logo, children }: { appName: string; logo: LogoState; children: ReactNode }) {
  const [current, setLogo] = useState(logo);
  const brand = useMemo(() => ({ appName, logo: current, setLogo }), [appName, current]);

  return <BrandContext.Provider value={brand}>{children}</BrandContext.Provider>;
}

export function useBrand(): Brand {
  const brand = useContext(BrandContext);

  if (brand === null) {
    throw new Error('useBrand() needs a <BrandProvider>.');
  }

  return brand;
}
