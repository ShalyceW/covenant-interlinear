<script setup lang="ts">
defineProps<{
    word: {
        id: number;
        hebrew: string;
        transliteration: string | null;
        english_gloss: string | null;
        strongs?: string | null;
    };
    showTransliteration: boolean;
    showGlosses: boolean;
    showStrongs?: boolean;
}>();

defineEmits<{ select: [wordId: number]; strongs: [code: string] }>();
</script>

<template>
    <!-- The Strong's link is its own button: buttons cannot be nested. -->
    <span class="word-group inline-flex min-w-8 flex-col items-center">
        <button
            type="button"
            class="group inline-flex w-full flex-col items-center rounded px-1.5 py-1 text-center transition hover:bg-amber-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-700"
            :aria-label="`Study ${word.hebrew}`"
            @click="$emit('select', word.id)"
        >
            <span class="hebrew-word leading-none group-hover:text-amber-900">{{
                word.hebrew
            }}</span>
            <span
                v-if="showTransliteration"
                dir="ltr"
                class="mt-1 text-[0.65em] text-stone-500 italic"
            >
                {{ word.transliteration || ' ' }}
            </span>
            <span
                v-if="showGlosses"
                dir="ltr"
                class="mt-0.5 max-w-28 text-[0.62em] leading-tight text-stone-700"
            >
                {{ word.english_gloss || ' ' }}
            </span>
        </button>
        <template v-if="showStrongs">
            <button
                v-if="word.strongs"
                type="button"
                dir="ltr"
                class="strongs-number rounded px-1 text-[0.6em] font-semibold text-amber-800 underline decoration-dotted underline-offset-2 hover:decoration-solid focus-visible:outline-2 focus-visible:outline-amber-700"
                :aria-label="`Open Strong's ${word.strongs} in the concordance`"
                @click="$emit('strongs', word.strongs)"
            >
                {{ word.strongs }}
            </button>
            <span v-else class="text-[0.6em]" aria-hidden="true">&nbsp;</span>
        </template>
    </span>
</template>

<style scoped>
.word-group {
    break-inside: avoid;
    vertical-align: top;
}
.hebrew-word {
    font-family: 'Noto Serif Hebrew', 'Times New Roman', serif;
    font-size: 1.55em;
}
</style>
