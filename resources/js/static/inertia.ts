/**
 * Stands in for @inertiajs/vue3 in the static GitHub Pages build (see the
 * alias in vite.static.config.ts), so the reader pages and components are
 * reused without modification. Only what the public reader uses is provided.
 */
import { defineComponent, h, watchEffect } from 'vue';
import { readerUrl } from '@/lib/reader';
import { visit } from './navigation';

const appName = import.meta.env.VITE_APP_NAME || 'Covenant Interlinear';

type VisitOptions = {
    replace?: boolean;
    preserveScroll?: boolean;
    preserveState?: boolean;
};

export const router = {
    visit(url: string, options: VisitOptions = {}) {
        return visit(url, options);
    },
    get(
        url: string,
        data: Record<string, string | number | boolean | null | undefined> = {},
        options: VisitOptions = {},
    ) {
        const query = new URLSearchParams();
        for (const [key, value] of Object.entries(data)) {
            if (value !== undefined && value !== null && value !== '') {
                query.set(key, String(value));
            }
        }
        const search = query.toString();

        return visit(search ? `${url}?${search}` : url, options);
    },
    patch() {
        // Editorial review requires the Laravel application.
        console.warn('Editing is unavailable in the static reader.');
    },
};

export const Link = defineComponent({
    name: 'StaticLink',
    inheritAttrs: false,
    props: { href: { type: String, required: true } },
    setup(props, { attrs, slots }) {
        function onClick(event: MouseEvent) {
            const target = (event.currentTarget as HTMLAnchorElement).target;
            if (
                event.defaultPrevented ||
                event.button !== 0 ||
                event.metaKey ||
                event.ctrlKey ||
                event.shiftKey ||
                event.altKey ||
                (target && target !== '_self')
            ) {
                return;
            }
            event.preventDefault();
            void visit(props.href);
        }

        return () =>
            h(
                'a',
                { ...attrs, href: readerUrl(props.href), onClick },
                slots.default?.(),
            );
    },
});

export const Head = defineComponent({
    name: 'StaticHead',
    props: { title: { type: String, default: '' } },
    setup(props) {
        watchEffect(() => {
            document.title = props.title
                ? `${props.title} - ${appName}`
                : appName;
        });

        return () => null;
    },
});
