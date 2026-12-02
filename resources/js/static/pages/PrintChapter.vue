<script setup lang="ts">
// Static counterpart of resources/views/print/chapter.blade.php.
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import { withLineBreaks } from '@/lib/reader';

defineProps<{
    book: { name: string; hebrew_name: string | null };
    chapter: {
        number: number;
        passages: Array<{
            id: number;
            reference: string;
            english_text: string;
            words: Array<{
                id: number;
                hebrew: string;
                english_gloss: string | null;
                strongs?: string | null;
            }>;
        }>;
    };
}>();

// The reader's Print link passes ?strongs=1 when its Strong's option is on.
const showStrongs = ref(
    typeof window !== 'undefined' &&
        new URLSearchParams(window.location.search).get('strongs') === '1',
);

function print() {
    window.print();
}
</script>

<template>
    <Head :title="`${book.name} ${chapter.number} — Interlinear`" />
    <div class="print-chapter">
        <div class="actions">
            <button type="button" @click="print">Print / Save as PDF</button>
            <label
                ><input v-model="showStrongs" type="checkbox" /> Show Strong’s
                numbers</label
            >
        </div>
        <header>
            <div>
                <div class="hebrew-title">{{ book.hebrew_name }}</div>
                <h1>{{ book.name }} {{ chapter.number }}</h1>
            </div>
            <small>Hebrew–English Interlinear Covenant of Christ</small>
        </header>
        <section
            v-for="passage in chapter.passages"
            :key="passage.id"
            class="passage"
        >
            <div>
                <p class="reference">{{ passage.reference }}</p>
                <div class="words" lang="he" dir="rtl">
                    <template
                        v-for="item in withLineBreaks(passage.words)"
                        :key="
                            'word' in item
                                ? item.word.id
                                : `break-${item.lineBreak}`
                        "
                    >
                        <span v-if="'lineBreak' in item" class="line-break" />
                        <span v-else class="word"
                            ><span class="heb">{{ item.word.hebrew }}</span
                            ><span class="gloss">{{
                                item.word.english_gloss || 'unresolved'
                            }}</span
                            ><span
                                v-if="showStrongs && item.word.strongs"
                                class="strongs"
                                >{{ item.word.strongs }}</span
                            ></span
                        >
                    </template>
                </div>
            </div>
            <div class="english">{{ passage.english_text }}</div>
        </section>
    </div>
</template>

<style>
@page {
    size: Letter;
    margin: 0.55in 0.55in 0.65in;
}
</style>

<style scoped>
.print-chapter {
    margin: 0 auto;
    max-width: 8.5in;
    padding: 0 0.25in 0.5in;
    background: white;
    color: #1c1917;
    font-family: Georgia, serif;
    font-size: 9.5pt;
}
header {
    border-bottom: 1.5pt solid #292524;
    margin-bottom: 12pt;
    padding-bottom: 8pt;
    display: flex;
    justify-content: space-between;
    align-items: end;
}
h1 {
    margin: 0;
    font-size: 20pt;
}
.hebrew-title {
    direction: rtl;
    font-size: 14pt;
    color: #57534e;
}
.passage {
    display: grid;
    grid-template-columns: 3fr 2fr;
    gap: 16pt;
    border-bottom: 0.5pt solid #d6d3d1;
    padding: 9pt 0;
    break-inside: avoid;
}
.reference {
    font:
        6.5pt Arial,
        sans-serif;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: #78716c;
    margin: 0 0 5pt;
}
.words {
    direction: rtl;
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    gap: 5pt 2pt;
}
.word {
    display: inline-flex;
    flex-direction: column;
    align-items: center;
    break-inside: avoid;
    white-space: nowrap;
    padding: 0 2pt;
}
.heb {
    font-family: 'Noto Serif Hebrew', 'Times New Roman', serif;
    font-size: 15pt;
    line-height: 1.1;
}
.gloss {
    direction: ltr;
    font:
        6.5pt Arial,
        sans-serif;
    margin-top: 2pt;
    color: #44403c;
}
.line-break {
    flex-basis: 100%;
    height: 0;
}
.strongs {
    direction: ltr;
    font:
        6pt Arial,
        sans-serif;
    margin-top: 1pt;
    color: #92400e;
}
.english {
    border-left: 0.5pt solid #d6d3d1;
    padding-left: 12pt;
    line-height: 1.45;
}
.actions {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 10px 0;
    font-family: Arial, sans-serif;
}
.actions label {
    display: flex;
    align-items: center;
    gap: 5px;
    font-size: 13px;
}
.actions button {
    border: 1px solid #a8a29e;
    border-radius: 3px;
    background: #f5f5f4;
    padding: 4px 10px;
}
@media print {
    .print-chapter {
        max-width: none;
        padding: 0;
    }
    .actions {
        display: none;
    }
}
</style>
