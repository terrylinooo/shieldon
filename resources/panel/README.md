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

The Shieldon logo (`src/assets/shieldon-logo.svg`) is a vector file,
imported with `?no-inline`, so Vite puts it in `assets/` under a hashed
name, never as a `data:` URL, and the bundle finds it relative to the
script; a Content-Security-Policy with `img-src 'self'` allows it. The
favicons in `public/` are copied as they are, beside `manifest.json`, where
`PanelAssets` points the Blade shell at them: `favicon.svg` is the logo's
shield and elephant (the logo's own mark file), and `favicon-32.png` and
`apple-touch-icon.png` (180 pixels, on white) are rendered from it:

    magick -background none -density 600 favicon.svg -resize 32x32 favicon-32.png
    magick -background none -density 600 favicon.svg -resize 180x180 \
        -background white -flatten apple-touch-icon.png

Use the official logo files unchanged: do not redraw or recolour them.

The logo sits in a brand box of its own at the top left (`Layout.tsx`),
above the menu: as tall as the top bar, with the same stripe and bottom
border, so the two read as one header row. On wider screens the side
column is pinned and only the menu scrolls; on small screens the brand box
heads the page above the wrapped menu. `LogoImage` (`Logo.tsx`) draws the
Shieldon logo and a custom one alike, 40 pixels high, object-contain.

Translations live in `src/i18n`: `en.ts` defines the keys, and the type
checker refuses a language that misses one.
