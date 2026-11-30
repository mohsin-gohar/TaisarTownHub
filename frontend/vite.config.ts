import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import path from 'path';
import {defineConfig} from 'vite';

/**
 * Base path is configurable at BUILD TIME so the same source can produce:
 *   - production root build  (default, base '/')
 *   - staging subfolder build (VITE_BASE_PATH=/staging/)
 *
 * Production behaviour is unchanged when VITE_BASE_PATH is unset.
 */
const basePath = process.env.VITE_BASE_PATH || '/';
const normalizedBase = basePath === '/' ? '' : basePath.replace(/\/+$/, '');

/**
 * Vite rewrites absolute URLs in index.html/CSS when `base` is set, but NOT
 * absolute string literals inside TypeScript/JSX (images, videos, SPA routes,
 * menu hrefs, history.pushState targets). This build-time transform prefixes
 * those literals from the ONE configured base path — no hardcoded staging
 * URLs are added to application components, and production output is untouched.
 */
const basePathLiterals = {
  name: 'taisartownhub-base-path-literals',
  enforce: 'pre' as const,
  transform(code: string, id: string) {
    if (!normalizedBase) return null;
    if (!/\.[cm]?[jt]sx?($|\?)/.test(id) || id.includes('node_modules')) return null;
    // SEO route paths are the single source of truth for prerendered filenames
    // and canonical production URLs; keep them unprefixed and handle the only
    // asset path (og-image) explicitly in seo.ts.
    if (id.replace(/\\/g, '/').endsWith('/src/config/seo.ts')) return null;
    // The helper itself defines the base sentinel values; leave it untouched.
    if (id.replace(/\\/g, '/').endsWith('/src/config/basePath.ts')) return null;

    const prefix = `${normalizedBase}/`;
    // ONLY static asset paths are rewritten here. Route paths stay unprefixed
    // in source so stripBase(window.location.pathname) keeps matching the route
    // tables; navigation code uses withBase() explicitly instead.
    const assetLiteral = /\.(?:jpe?g|png|svg|webp|gif|mp4|webmanifest|ico|woff2?|ttf)$/i;
    return {
      code: code.replace(
        /(["'`])(\/[A-Za-z0-9_.~/?=&%#:-]*)\1/g,
        (whole: string, quote: string, value: string) => {
          if (value.startsWith(prefix)) return whole;
          if (!assetLiteral.test(value) && value !== '/sw.js') return whole;
          return `${quote}${prefix}${value.slice(1)}${quote}`;
        },
      ),
      map: null,
    };
  },
};

export default defineConfig(({ mode }) => {
  const isProduction = mode === 'production'
    || process.env.VITE_APP_MODE === 'production'
    || process.env.VITE_APP_MODE === 'public';
  const alias: Array<{ find: string | RegExp; replacement: string }> = [
    { find: '@', replacement: path.resolve(import.meta.dirname, '.') },
  ];
  if (isProduction) {
    // Alias erpSeed to an empty module so no demo credentials/CNICs ship.
    alias.push({
      find: '../data/erpSeed',
      replacement: path.resolve(import.meta.dirname, 'src/data/erpSeed.empty.ts'),
    });
    // Public/production builds never use the large demo seed arrays
    // (PUBLIC_DEMO_DATA=false). Swap them for tiny stubs so the initial bundle
    // stays small; demo builds keep the full modules.
    if (process.env.VITE_APP_MODE !== 'demo') {
      alias.push(
        {
          find: /^.*data\/publicSeed$/,
          replacement: path.resolve(import.meta.dirname, 'src/data/publicSeed.light.ts'),
        },
        {
          find: /^.*data\/agencyVideosSeed$/,
          replacement: path.resolve(import.meta.dirname, 'src/data/agencyVideosSeed.light.ts'),
        },
        {
          find: /^.*data\/publicPresentationDemo$/,
          replacement: path.resolve(import.meta.dirname, 'src/data/publicPresentationDemo.light.ts'),
        },
      );
    }
  }
  return {
    base: basePath,
    plugins: [basePathLiterals, react(), tailwindcss()],
    resolve: { alias },
    build: {
      cssMinify: 'esbuild' as const,
    },
    server: {
      hmr: process.env.DISABLE_HMR !== 'true',
      watch: process.env.DISABLE_HMR === 'true' ? null : {},
    },
  };
});
