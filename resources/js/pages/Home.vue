<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import HebrewWord from '@/components/HebrewWord.vue';
import PublicShell from '@/components/PublicShell.vue';
import logoDark from '../../images/logo-dark.png';
import logo from '../../images/logo.png';

const props = defineProps<{
    books: Array<{
        slug: string;
        name: string;
        hebrew_name: string | null;
        chapters: number[];
    }>;
}>();

const firstChapter = computed(() => {
    const book = props.books.find((item) => item.chapters.length);

    return book ? `/library/${book.slug}/${book.chapters[0]}` : '/concordance';
});

const sample = {
    id: 0,
    hebrew: 'וַיֹּאמֶר',
    transliteration: 'va-yomer',
    english_gloss: 'and-he-said',
};

const steps = [
    {
        title: 'Choose a book and chapter',
        text: 'Pick a chapter from the list below, or use the Book and Chapter menus at the top of the reader. The arrows at the foot of each chapter take you to the previous or next one.',
    },
    {
        title: 'Read each verse word by word',
        text: 'The Hebrew sits on the left, read right to left. Under each Hebrew word is its English gloss, and the verse’s English translation runs alongside on the right.',
    },
    {
        title: 'Turn the layers on and off',
        text: 'Use the Transliteration, Glosses and English checkboxes to show only what you need. Transliteration starts off; switch it on to sound out the Hebrew.',
    },
    {
        title: 'Size and print',
        text: 'A− and A+ make the text smaller or larger. Print opens a clean, printable copy of the chapter.',
    },
    {
        title: 'Study any word',
        text: 'Click a Hebrew word to open its word study. Occurrences lists every place the word appears, in the Covenant of Christ and in the Hebrew Bible. Lexicon gives its dictionary entry and Strong’s number, Morphology its grammar, and Sources where the data comes from.',
    },
    {
        title: 'Search the concordance',
        text: 'The Concordance searches every published word. Type Hebrew, a transliteration, or an English gloss to see where a word is used.',
    },
];

const conventions = [
    ['and-he-said', 'Hyphens join the English for a single Hebrew word.'],
    [
        'and- the- in- to- from- like-',
        'Hebrew prefixes are spelled out at the start of a gloss.',
    ],
    [
        'the-sons-of',
        'A word ending in -of is joined to the word after it, as in “the sons of Laman”.',
    ],
    ['his-hand, to-them', 'Pronoun endings are spelled out.'],
    ['LORD', 'The divine name יהוה, transliterated YHWH.'],
    ['/', 'A line break in poetry, such as the Isaiah chapters.'],
    [
        'u-Nefi',
        'In transliterations a hyphen separates a prefix, and names are capitalized.',
    ],
];
</script>

<template>
    <Head title="Home" />
    <PublicShell>
        <main class="mx-auto max-w-[1180px] px-4 pb-20 sm:px-7">
            <section
                class="grid items-center gap-8 border-b border-stone-300 py-10 md:grid-cols-[minmax(0,380px)_1fr] md:gap-14 md:py-14"
            >
                <img
                    :src="logo"
                    alt="Hebrew-English Covenant of Christ Interlinear"
                    width="720"
                    height="673"
                    class="mx-auto w-64 md:w-full dark:hidden"
                />
                <img
                    :src="logoDark"
                    alt="Hebrew-English Covenant of Christ Interlinear"
                    width="720"
                    height="673"
                    loading="lazy"
                    class="mx-auto hidden w-64 md:w-full dark:block"
                />
                <div class="text-center md:text-left">
                    <p
                        class="text-xs font-semibold tracking-[0.25em] text-amber-800 uppercase"
                    >
                        Hebrew · Transliteration · Glosses · Concordance
                    </p>
                    <h1
                        class="mt-3 font-serif text-4xl leading-tight text-navy sm:text-5xl"
                    >
                        Study the Hebrew text word by word
                    </h1>
                    <p class="mt-5 text-lg leading-relaxed text-stone-700">
                        A Hebrew–English interlinear of the Covenant of Christ.
                        Every Hebrew word is shown with a transliteration and an
                        English gloss beside the verse’s English translation,
                        and every word links to a study of where else it is
                        used.
                    </p>
                    <div
                        class="mt-7 flex flex-wrap justify-center gap-3 md:justify-start"
                    >
                        <Link
                            :href="firstChapter"
                            class="rounded bg-navy px-5 py-2.5 font-medium text-white hover:bg-navy-deep"
                            >Start reading</Link
                        >
                        <Link
                            href="/concordance"
                            class="rounded border border-stone-400 bg-white px-5 py-2.5 font-medium text-stone-800 hover:border-stone-600"
                            >Search the concordance</Link
                        >
                    </div>
                </div>
            </section>

            <section class="border-b border-stone-300 py-12">
                <h2 class="font-serif text-3xl text-navy">
                    How the reader works
                </h2>
                <div
                    class="mt-8 grid gap-10 lg:grid-cols-[260px_1fr] lg:gap-14"
                >
                    <figure
                        class="self-start rounded border border-stone-300 bg-paper-raised p-6 text-center"
                    >
                        <div
                            class="pointer-events-none flex justify-center text-[1.6rem]"
                            dir="rtl"
                            lang="he"
                        >
                            <HebrewWord
                                :word="sample"
                                show-transliteration
                                show-glosses
                            />
                        </div>
                        <figcaption
                            class="mt-5 space-y-1.5 text-left text-sm text-stone-600"
                        >
                            <p>
                                <strong class="text-stone-900">Hebrew</strong>,
                                read right to left
                            </p>
                            <p>
                                <strong class="text-stone-900"
                                    >Transliteration</strong
                                >, how it sounds
                            </p>
                            <p>
                                <strong class="text-stone-900">Gloss</strong>,
                                what it means
                            </p>
                        </figcaption>
                    </figure>
                    <ol class="grid gap-x-10 gap-y-7 sm:grid-cols-2">
                        <li
                            v-for="(step, index) in steps"
                            :key="step.title"
                            class="flex gap-4"
                        >
                            <span
                                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full border border-amber-700 font-serif text-amber-800"
                                >{{ index + 1 }}</span
                            >
                            <div>
                                <h3 class="font-semibold text-stone-900">
                                    {{ step.title }}
                                </h3>
                                <p
                                    class="mt-1 text-[0.95rem] leading-relaxed text-stone-700"
                                >
                                    {{ step.text }}
                                </p>
                            </div>
                        </li>
                    </ol>
                </div>
            </section>

            <section class="border-b border-stone-300 py-12">
                <h2 class="font-serif text-3xl text-navy">
                    Reading the glosses
                </h2>
                <p class="mt-3 max-w-3xl leading-relaxed text-stone-700">
                    A gloss is a short, literal English rendering of one Hebrew
                    word, chosen for that verse. Glosses follow the Hebrew
                    closely, so they read differently from the English
                    translation.
                </p>
                <dl class="mt-6 grid gap-x-10 gap-y-4 md:grid-cols-2">
                    <div
                        v-for="[example, meaning] in conventions"
                        :key="example"
                        class="flex flex-col gap-1 border-l-2 border-amber-600/60 pl-4 sm:flex-row sm:gap-4"
                    >
                        <dt
                            class="shrink-0 font-mono text-sm text-stone-900 sm:w-44"
                        >
                            {{ example }}
                        </dt>
                        <dd class="text-[0.95rem] text-stone-700">
                            {{ meaning }}
                        </dd>
                    </div>
                </dl>
            </section>

            <section class="py-12">
                <h2 class="font-serif text-3xl text-navy">The books</h2>
                <p class="mt-3 max-w-3xl leading-relaxed text-stone-700">
                    Chapters follow the Hebrew edition, so a chapter here can
                    span several chapters of the English verse numbering. The
                    verse references are shown beside each verse.
                </p>
                <div class="mt-7 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <article
                        v-for="book in books"
                        :key="book.slug"
                        class="rounded border border-stone-300 bg-paper-raised p-5"
                    >
                        <div class="flex items-baseline justify-between gap-3">
                            <h3 class="font-serif text-xl text-stone-900">
                                <Link
                                    :href="`/library/${book.slug}/${book.chapters[0]}`"
                                    class="hover:text-amber-800"
                                    >{{ book.name }}</Link
                                >
                            </h3>
                            <span
                                v-if="book.hebrew_name"
                                class="font-serif text-lg text-stone-500"
                                dir="rtl"
                                lang="he"
                                >{{ book.hebrew_name }}</span
                            >
                        </div>
                        <nav
                            class="mt-3 flex flex-wrap gap-1.5"
                            :aria-label="`${book.name} chapters`"
                        >
                            <Link
                                v-for="number in book.chapters"
                                :key="number"
                                :href="`/library/${book.slug}/${number}`"
                                class="min-w-8 rounded border border-stone-300 bg-white px-2 py-1 text-center text-sm text-stone-700 hover:border-amber-700 hover:text-amber-800"
                                >{{ number }}</Link
                            >
                        </nav>
                    </article>
                </div>
            </section>
        </main>
    </PublicShell>
</template>
