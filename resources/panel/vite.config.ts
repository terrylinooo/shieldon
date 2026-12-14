/// <reference types="vitest/config" />
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vite';

// The panel is built into the package's public/ directory, which
// `php artisan shieldon:install` copies to the app's public/vendor/shieldon.
// The Blade shell reads manifest.json to find the entry; relative URLs let
// the files work under any path the app serves them from.
export default defineConfig({
  plugins: [react(), tailwindcss()],
  base: './',
  build: {
    outDir: fileURLToPath(new URL('../../public', import.meta.url)),
    emptyOutDir: true,
    manifest: 'manifest.json',
    rolldownOptions: {
      input: 'src/main.tsx',
    },
  },
  test: {
    environment: 'jsdom',
    setupFiles: ['./test/setup.ts'],
    css: false,
    restoreMocks: true,
    coverage: {
      provider: 'v8',
      // The CAPTCHA drivers' browser scripts ship with the PHP package,
      // outside this directory, but are tested here (jsdom). inline.js is
      // a template Html::script() fills in: the tests run it in a page of
      // its own, where coverage cannot follow. ../vite is the honeypot's
      // Vite plugin, also shipped with the package and tested here.
      include: ['src/**', '../../src/Core/Captcha/scripts/**', '../vite/**'],
      exclude: ['../../src/Core/Captcha/scripts/inline.js'],
      allowExternal: true,
      reporter: ['text', 'html', 'lcov'],
      reportsDirectory: './coverage',
      thresholds: {
        statements: 100,
        branches: 100,
        functions: 100,
        lines: 100,
      },
    },
  },
});
