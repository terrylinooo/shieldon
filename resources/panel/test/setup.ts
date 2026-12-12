import '@testing-library/jest-dom/vitest';
import { cleanup } from '@testing-library/react';
import { afterEach } from 'vitest';

afterEach(() => {
  cleanup();
  // The language picked in the account menu. Tests that run in Node (the
  // Vite plugin's) have no window.
  if (typeof window !== 'undefined') {
    window.localStorage.clear();
  }
});
