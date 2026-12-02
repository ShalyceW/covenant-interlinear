import type { Component } from 'vue';
import { nextTick, ref, shallowRef } from 'vue';
import { appPath, readerUrl } from '@/lib/reader';
import { NotFoundError } from './data';

export type StaticPage = {
    component: Component;
    props: Record<string, unknown>;
    /** Pages with the same key are updated in place rather than remounted. */
    key: string;
};

export type Resolution = StaticPage | { redirect: string };
export type Resolver = (
    path: string,
    query: URLSearchParams,
) => Promise<Resolution>;

export const page = shallowRef<StaticPage | null>(null);
export const navigating = ref(false);
let latestVisit = 0;
let resolve: Resolver = () =>
    Promise.reject(new Error('The static reader router has not started.'));
let notFound: Component | null = null;

function scrollAfterVisit(hash: string): void {
    const target = hash
        ? document.getElementById(decodeURIComponent(hash.slice(1)))
        : null;
    if (target) {
        target.scrollIntoView();
    } else {
        window.scrollTo(0, 0);
    }
}

/** Render the page for the current location. */
export async function render(
    options: { scroll?: boolean } = {},
): Promise<void> {
    const visit = ++latestVisit;
    navigating.value = true;
    try {
        const url = new URL(window.location.href);
        const resolution = await resolve(
            appPath(url.pathname),
            url.searchParams,
        );
        if (visit !== latestVisit) {
            return;
        }
        if ('redirect' in resolution) {
            window.history.replaceState(
                null,
                '',
                readerUrl(resolution.redirect),
            );

            return render(options);
        }

        page.value = resolution;
        if (options.scroll !== false) {
            await nextTick();
            scrollAfterVisit(url.hash);
        }
    } catch (error) {
        if (visit !== latestVisit) {
            return;
        }
        if (!(error instanceof NotFoundError)) {
            console.error(error);
        }
        page.value = {
            component: notFound!,
            props: { failed: !(error instanceof NotFoundError) },
            key: 'not-found',
        };
    } finally {
        if (visit === latestVisit) {
            navigating.value = false;
        }
    }
}

/** Navigate to an app-relative URL such as /library/1nefi/1#passage-3. */
export function visit(
    href: string,
    options: { replace?: boolean; preserveScroll?: boolean } = {},
): Promise<void> {
    const url = readerUrl(href);
    if (options.replace) {
        window.history.replaceState(null, '', url);
    } else {
        window.history.pushState(null, '', url);
    }

    return render({ scroll: !options.preserveScroll });
}

export function startRouter(
    resolver: Resolver,
    notFoundPage: Component,
): Promise<void> {
    resolve = resolver;
    notFound = notFoundPage;
    window.addEventListener('popstate', () => void render());

    return render();
}
