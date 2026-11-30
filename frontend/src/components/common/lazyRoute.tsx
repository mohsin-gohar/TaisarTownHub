import React, { useEffect, useState } from 'react';

/**
 * Route-level lazy loading with explicit recovery.
 *
 * `React.lazy` on its own caches a *rejected* chunk promise forever: a failed
 * or silently stalled chunk request leaves a Suspense fallback on screen for
 * the rest of the tab's life. That was the failure mode which forced these
 * public pages back to static imports in 5adaff9. This helper keeps the
 * code-splitting benefit but adds:
 *
 *  1. a timeout, so a stalled request becomes a recoverable error,
 *  2. a visible error state with retry / reload actions,
 *  3. an idempotent `preload()` used to warm chunks before navigation, and
 *  4. `retry()` to drop the cached promise so the import is re-attempted.
 *
 * Dynamic import specifiers stay statically analysable string literals, so
 * Vite resolves / base-prefixes the emitted chunk URLs at build time.
 */
export interface RouteModule<P extends object> {
  default: React.ComponentType<P>;
}

export interface LazyRouteHandle<P extends object> {
  LazyRoute: React.FC<P>;
  /** Start loading the chunk now; errors are swallowed (the route will report them). */
  preload: () => void;
  /** Forget a failed/stalled result so the next attempt performs a fresh import. */
  retry: () => void;
}

const DEFAULT_TIMEOUT_MS = 10_000;

export function createLazyRoute<P extends object>(
  load: () => Promise<RouteModule<P>>,
  displayName: string,
  timeoutMs: number = DEFAULT_TIMEOUT_MS,
): LazyRouteHandle<P> {
  let modulePromise: Promise<React.ComponentType<P>> | null = null;
  let resolved: React.ComponentType<P> | null = null;

  const getModule = (): Promise<React.ComponentType<P>> => {
    if (resolved) return Promise.resolve(resolved);
    if (!modulePromise) {
      let timer: ReturnType<typeof setTimeout> | undefined;
      const timeout = new Promise<never>((_, reject) => {
        timer = setTimeout(() => reject(new Error(`Timed out loading ${displayName}`)), timeoutMs);
      });
      modulePromise = Promise.race([load().then((module) => module.default), timeout])
        .then((component) => {
          resolved = component;
          return component;
        })
        .catch((error: unknown) => {
          // Let a later render/retry start a brand-new import attempt.
          modulePromise = null;
          throw error;
        })
        .finally(() => {
          if (timer !== undefined) clearTimeout(timer);
        });
    }
    return modulePromise;
  };

  const retry = () => {
    modulePromise = null;
    resolved = null;
  };

  const LazyRoute: React.FC<P> = (props) => {
    // A component is a function, so it must be wrapped: React would otherwise
    // treat it as a lazy useState initialiser and call it with no props.
    const [component, setComponent] = useState<React.ComponentType<P> | null>(() => resolved);
    const [error, setError] = useState<Error | null>(null);
    const [attempt, setAttempt] = useState(0);

    useEffect(() => {
      let active = true;
      if (resolved) {
        setComponent(() => resolved as React.ComponentType<P>);
        return () => { active = false; };
      }
      setError(null);
      getModule()
        .then((loaded) => {
          if (active) setComponent(() => loaded);
        })
        .catch((reason: unknown) => {
          if (active) setError(reason instanceof Error ? reason : new Error(String(reason)));
        });
      return () => { active = false; };
    }, [attempt]);

    if (component) return React.createElement(component, props);

    if (error) {
      return (
        <div role="alert" className="min-h-[50vh] flex flex-col items-center justify-center gap-4 px-6 text-center">
          <h2 className="font-serif-luxury text-2xl font-bold text-white">Couldn&apos;t load this page</h2>
          <p className="text-sm text-slate-400 max-w-md">
            The page code could not be fetched. Check your connection and try again — your place in the site is preserved.
          </p>
          <div className="flex flex-wrap items-center justify-center gap-3">
            <button
              type="button"
              onClick={() => {
                retry();
                setComponent(null);
                setError(null);
                setAttempt((value) => value + 1);
              }}
              className="rounded-xl bg-[#E7C878] px-5 py-2.5 text-sm font-bold text-[#0B1220] hover:bg-[#F3C464]"
            >
              Try again
            </button>
            <button
              type="button"
              onClick={() => window.location.reload()}
              className="rounded-xl border border-slate-600 px-5 py-2.5 text-sm font-semibold text-slate-200 hover:border-[#E7C878] hover:text-white"
            >
              Reload page
            </button>
          </div>
        </div>
      );
    }

    return (
      <div role="status" aria-live="polite" className="min-h-[50vh] flex items-center justify-center text-slate-400">
        Loading content…
      </div>
    );
  };
  LazyRoute.displayName = `LazyRoute(${displayName})`;

  return {
    LazyRoute,
    preload: () => { void getModule().catch(() => { /* the route renders the retry UI */ }); },
    retry,
  };
}
