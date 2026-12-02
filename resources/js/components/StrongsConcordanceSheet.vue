<script setup lang="ts">
import {
    BookOpenText,
    ExternalLink,
    Languages,
    LoaderCircle,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { strongsPage } from '@/lib/strongs';

// code: the Strong's reference clicked (H591, H3925G, G2424); label: what it is
// for, such as the headword.
const props = defineProps<{ code: string | null; label?: string }>();
const emit = defineEmits<{ close: []; escape: [event: KeyboardEvent] }>();

const page = computed(() => (props.code ? strongsPage(props.code) : null));
const loading = ref(false);
watch(
    () => page.value?.url,
    (url) => {
        loading.value = Boolean(url);
    },
    { immediate: true },
);

const description = computed(() => {
    if (!page.value) return '';
    const parts = [page.value.number];
    if (props.code && props.code.toUpperCase() !== page.value.number) {
        parts[0] += ` (from ${props.code})`;
    }
    if (props.label) parts.push(props.label);

    return parts.join(' · ');
});
</script>

<template>
    <Sheet
        :open="Boolean(page)"
        @update:open="(open: boolean) => !open && emit('close')"
    >
        <SheetContent
            side="bottom"
            class="mx-auto h-[94dvh] w-full max-w-4xl gap-0 overflow-hidden rounded-t-[1.75rem] border-stone-300 bg-paper-raised p-0 sm:bottom-4 sm:h-[min(88dvh,52rem)] sm:rounded-[1.75rem] sm:border"
            @escape-key-down="(event: KeyboardEvent) => emit('escape', event)"
        >
            <SheetHeader
                class="gap-3 border-b border-stone-300 px-4 py-3 pr-12 text-left sm:px-6 sm:py-4 sm:pr-14"
            >
                <div class="flex items-center gap-3">
                    <span
                        class="flex size-10 shrink-0 items-center justify-center rounded-full bg-amber-700/15 text-amber-800"
                    >
                        <Languages class="size-5" aria-hidden="true" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <SheetTitle class="truncate text-base sm:text-lg">
                            Strong's Concordance
                        </SheetTitle>
                        <SheetDescription>{{ description }}</SheetDescription>
                    </div>
                    <a
                        v-if="page"
                        :href="page.url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="hidden min-h-10 shrink-0 items-center gap-2 rounded-full border border-stone-300 px-4 text-sm font-medium hover:bg-paper-shade focus-visible:outline-2 focus-visible:outline-amber-700 sm:inline-flex"
                    >
                        Open in browser
                        <ExternalLink class="size-4" aria-hidden="true" />
                    </a>
                </div>
                <a
                    v-if="page"
                    :href="page.url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex w-fit items-center gap-1.5 text-sm font-medium text-amber-800 underline underline-offset-4 sm:hidden"
                >
                    Open in browser
                    <ExternalLink class="size-4" aria-hidden="true" />
                </a>
                <p class="flex items-center gap-1.5 text-xs text-stone-500">
                    <BookOpenText class="size-3.5" aria-hidden="true" />
                    KJV word data and concordance provided by Blue Letter Bible.
                </p>
            </SheetHeader>

            <div
                class="relative min-h-0 flex-1 bg-stone-100"
                :aria-busy="loading"
            >
                <div
                    v-if="loading"
                    class="absolute inset-0 z-10 flex items-center justify-center bg-paper-raised/85"
                >
                    <div
                        class="flex items-center gap-3 rounded-full border border-stone-300 bg-paper-raised px-5 py-3 text-sm shadow-sm"
                    >
                        <LoaderCircle
                            class="size-5 animate-spin text-amber-800"
                            aria-hidden="true"
                        />
                        Loading concordance…
                    </div>
                </div>
                <!-- No allow-top-navigation: Blue Letter Bible's pages try to replace the
                     whole tab when framed, and the sandbox keeps the reader in place. -->
                <iframe
                    v-if="page"
                    :key="page.url"
                    :src="page.url"
                    :title="`Strong's ${page.number} on Blue Letter Bible`"
                    class="h-full w-full bg-white"
                    loading="eager"
                    referrerpolicy="strict-origin-when-cross-origin"
                    sandbox="allow-forms allow-popups allow-popups-to-escape-sandbox allow-same-origin allow-scripts"
                    @load="loading = false"
                />
            </div>
        </SheetContent>
    </Sheet>
</template>
