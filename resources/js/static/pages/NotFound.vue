<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import PublicShell from '@/components/PublicShell.vue';

defineProps<{ failed?: boolean }>();
</script>

<template>
    <Head :title="failed ? 'Unavailable' : 'Not found'" />
    <PublicShell>
        <main class="mx-auto max-w-2xl px-4 py-20 text-center sm:px-7">
            <h1 class="font-serif text-4xl">
                {{
                    failed ? 'Scripture could not be loaded' : 'Page not found'
                }}
            </h1>
            <p class="mt-4 text-stone-600">
                {{
                    failed
                        ? 'Check your connection and try again.'
                        : 'This chapter or page is not part of the published reader.'
                }}
            </p>
            <Link
                href="/"
                class="mt-8 inline-block rounded bg-stone-900 px-5 py-3 text-white"
                >Open the reader</Link
            >
        </main>
    </PublicShell>
</template>
