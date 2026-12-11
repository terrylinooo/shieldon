# Shieldon admin panel

React 19, TypeScript, Tailwind CSS 4 and Vite. The panel talks only to the
JSON API under `shieldon.panel.path`/api (see `src/Laravel/Http/Panel`).

The build goes to the package's `public/` directory, which is committed:
host apps get it with `php artisan shieldon:install` (or
`vendor:publish --tag=shieldon-assets --force`) and never need Node.
Rebuild and commit `public/` whenever you change anything here.

    npm ci
    npm run lint
    npm run typecheck
    npm test
    npm run coverage
    npm run build

`npm run coverage` fails below 100% statements, branches, functions or
lines; CI runs it. Cover a new branch with a test, or remove it if no
input can reach it.

The panel is light only: one palette in `src/index.css`, no `dark:`
variants and no theme switcher. `:root` sets `color-scheme: light` so
native controls stay light on a dark system; keep it that way.

The Shieldon logo (`src/assets/shieldon-logo.png`) is imported, so Vite
puts it in `assets/` under a hashed name and the bundle finds it relative
to the script. The favicons in `public/` (`favicon-32.png`,
`apple-touch-icon.png`, cut from the logo's shield) are copied as they are,
beside `manifest.json`, where `PanelAssets` points the Blade shell at them.
Use the official logo file unchanged; optimise images losslessly only.

Translations live in `src/i18n`: `en.ts` defines the keys, and the type
checker refuses a language that misses one.
