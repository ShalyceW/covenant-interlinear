/**
 * The public reader runs in two places: inside Laravel (Inertia) and as the
 * static GitHub Pages build (vite.static.config.ts), which is served from a
 * sub-path such as /covenant-interlinear/.
 */
export const isStaticReader = import.meta.env.VITE_STATIC_READER === 'true';

const basePath = isStaticReader
    ? import.meta.env.BASE_URL.replace(/\/$/, '')
    : '';

/** Prefix an app-relative path such as /library/1nefi/1 with the deploy base. */
export function readerUrl(path: string): string {
    return `${basePath}${path}`;
}

/** Strip the deploy base from a location pathname. */
export function appPath(pathname: string): string {
    const path =
        basePath && pathname.startsWith(basePath)
            ? pathname.slice(basePath.length)
            : pathname;

    return path.replace(/\/+$/, '') || '/';
}
