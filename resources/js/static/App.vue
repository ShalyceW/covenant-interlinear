<script setup lang="ts">
import { navigating, page } from './navigation';
</script>

<template>
    <div
        v-if="navigating"
        class="fixed inset-x-0 top-0 z-[60] h-0.5 animate-pulse bg-gray-600 print:hidden"
        role="progressbar"
        aria-label="Loading"
    />
    <component
        :is="page.component"
        v-if="page"
        :key="page.key"
        v-bind="page.props"
    />
    <div
        v-else
        class="reader-theme flex min-h-screen items-center justify-center bg-paper font-serif text-stone-500"
    >
        Loading the interlinear…
    </div>
</template>
