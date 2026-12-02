<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { isStaticReader } from '@/lib/reader';
import markDark from '../../images/logo-mark-dark.png';
import mark from '../../images/logo-mark.png';
</script>

<template>
    <div class="reader-theme min-h-screen bg-paper text-stone-900">
        <header
            class="border-b border-stone-300/80 bg-paper-raised/95 print:hidden"
        >
            <div
                class="mx-auto flex max-w-[1480px] items-center justify-between px-4 py-3 sm:px-7"
            >
                <Link
                    href="/"
                    class="flex items-center gap-3 font-serif text-lg leading-tight tracking-wide text-navy"
                >
                    <img
                        :src="mark"
                        alt=""
                        width="56"
                        height="40"
                        class="h-10 w-auto shrink-0 dark:hidden"
                    />
                    <img
                        :src="markDark"
                        alt=""
                        width="56"
                        height="40"
                        loading="lazy"
                        class="hidden h-10 w-auto shrink-0 dark:block"
                    />
                    <span class="hidden sm:inline"
                        >Covenant of Christ Interlinear</span
                    >
                    <span class="sr-only sm:hidden"
                        >Covenant of Christ Interlinear</span
                    >
                </Link>
                <nav
                    class="flex items-center gap-3 text-sm text-stone-600 sm:gap-5"
                >
                    <Link href="/" class="hover:text-stone-950">Home</Link>
                    <Link href="/read" class="hover:text-stone-950"
                        >Reader</Link
                    >
                    <Link href="/concordance" class="hover:text-stone-950"
                        >Concordance</Link
                    >
                    <a
                        v-if="!isStaticReader"
                        href="/admin"
                        class="hover:text-stone-950"
                        >Admin</a
                    >
                </nav>
            </div>
        </header>
        <slot />
    </div>
</template>
