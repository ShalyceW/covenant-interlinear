/**
 * Reads the JSON written by `php artisan reader:export-static` and assembles
 * the same payloads the Laravel controllers return, so the existing reader
 * pages and WordStudyPanel can render them unchanged.
 */

export type ManifestChapter = {
    id: number;
    number: number;
    source_url: string;
};
export type ManifestBook = {
    id: number;
    slug: string;
    name: string;
    hebrew_name: string | null;
    chapters: ManifestChapter[];
};
export type Manifest = {
    version: string;
    morphology_base_url: string;
    shards: { words: number; passages: number; groups: number };
    books: ManifestBook[];
};

type WordDetails = {
    hebrew: string;
    normalized: string;
    transliteration?: string;
    english_gloss?: string;
    morphology?: number;
    lemma_id?: number;
    match_type: string;
    group: number;
    passage_id: number;
    reference: string;
    hebrew_scripture?: string;
    chapter_id: number;
    source_morphology?: boolean;
    annotation?: string;
};
type WordShard = { morphology: unknown[]; words: Record<number, WordDetails> };
type PassageContext = {
    reference: string;
    english: string;
    book_slug: string;
    chapter: number;
    words: Array<[number, string]>;
};
type LemmaFile = {
    lemma: Record<string, unknown> & { source_reference?: string | null };
    biblical_references: {
        sources: string[];
        urls: Array<string | null>;
        rows: Array<[string, string | null, number, number, number]>;
    };
};
type ConcordanceLemma = {
    hebrew: string;
    normalized: string;
    transliteration: string | null;
    definition: string | null;
    strongs_number: string | null;
};
type ConcordanceEntry = {
    word_id: number;
    group: number;
    lemma_id?: number;
    hebrew?: string;
    normalized?: string;
    transliteration?: string;
    definition?: string;
    match_type: string;
    occurrence_count: number;
    terms?: string[];
    forms?: string[];
    lemmas?: number[];
};
type ConcordanceIndex = {
    lemmas: Record<number, ConcordanceLemma>;
    entries: ConcordanceEntry[];
};

export class NotFoundError extends Error {}

const PER_PAGE = 50;
const dataUrl = `${import.meta.env.BASE_URL}data/`;
const cache = new Map<string, Promise<unknown>>();
let manifestRequest: Promise<Manifest> | null = null;

async function fetchJson<T>(url: string, init?: RequestInit): Promise<T> {
    const response = await fetch(url, init);
    if (response.status === 404) {
        throw new NotFoundError(url);
    }
    if (!response.ok) {
        throw new Error(`Could not load ${url} (${response.status})`);
    }

    return (await response.json()) as T;
}

export function loadManifest(): Promise<Manifest> {
    manifestRequest ??= fetchJson<Manifest>(`${dataUrl}manifest.json`, {
        cache: 'no-cache',
    }).catch((error: unknown) => {
        manifestRequest = null;
        throw error;
    });

    return manifestRequest;
}

/** Fetch an exported file once per session, versioned to bust stale caches. */
async function load<T>(path: string): Promise<T> {
    const { version } = await loadManifest();
    let request = cache.get(path) as Promise<T> | undefined;
    if (!request) {
        request = fetchJson<T>(`${dataUrl}${path}?v=${version}`);
        request.catch(() => cache.delete(path));
        cache.set(path, request);
    }

    return request;
}

export async function findChapter(slug: string, number: number) {
    const manifest = await loadManifest();
    const book = manifest.books.find((item) => item.slug === slug);
    if (!book || !book.chapters.some((item) => item.number === number)) {
        throw new NotFoundError(`${slug} ${number}`);
    }

    return {
        manifest,
        book,
        chapter: await load<any>(`chapters/${slug}/${number}.json`),
    };
}

function shard(id: number, size: number): number {
    return Math.floor(id / size);
}

/** PHP rawurlencode(), which also escapes !'()* unlike encodeURIComponent. */
function rawUrlEncode(value: string): string {
    return encodeURIComponent(value).replace(
        /[!'()*]/g,
        (character) => `%${character.charCodeAt(0).toString(16).toUpperCase()}`,
    );
}

function lastPage(count: number): number {
    return Math.max(1, Math.ceil(count / PER_PAGE));
}

/** Mirrors ScriptureController::wordStudy for anonymous readers. */
export async function loadWordStudy(
    wordId: number,
    page: number,
    biblePage: number,
): Promise<any> {
    const manifest = await loadManifest();
    const words = await load<WordShard>(
        `words/${shard(wordId, manifest.shards.words)}.json`,
    );
    const word = words.words[wordId];
    if (!word) {
        return null;
    }

    page = Math.max(1, page);
    biblePage = Math.max(1, biblePage);
    const [lemmaFile, groups] = await Promise.all([
        word.lemma_id ? load<LemmaFile>(`lemmas/${word.lemma_id}.json`) : null,
        load<Record<number, Array<[number, number]>>>(
            `groups/${shard(word.group, manifest.shards.groups)}.json`,
        ),
    ]);

    const occurrences = groups[word.group] ?? [];
    const pageOccurrences = occurrences.slice(
        (page - 1) * PER_PAGE,
        page * PER_PAGE,
    );
    const passageShards = [
        ...new Set(
            pageOccurrences.map(([, passageId]) =>
                shard(passageId, manifest.shards.passages),
            ),
        ),
    ];
    const passages = Object.assign(
        {},
        ...(await Promise.all(
            passageShards.map((id) =>
                load<Record<number, PassageContext>>(`passages/${id}.json`),
            ),
        )),
    ) as Record<number, PassageContext>;

    const references = lemmaFile?.biblical_references;
    const rows = references?.rows ?? [];
    const chapterSource = manifest.books
        .flatMap((book) => book.chapters)
        .find((chapter) => chapter.id === word.chapter_id)?.source_url;

    return {
        word: {
            id: wordId,
            hebrew: word.hebrew,
            normalized: word.normalized,
            transliteration: word.transliteration ?? null,
            english_gloss: word.english_gloss ?? null,
            morphology:
                word.morphology === undefined
                    ? null
                    : words.morphology[word.morphology],
        },
        review: null,
        lemma: lemmaFile?.lemma ?? null,
        match_type: word.match_type,
        occurrence_count: occurrences.length,
        pagination: {
            page,
            per_page: PER_PAGE,
            last_page: lastPage(occurrences.length),
        },
        occurrences: pageOccurrences.map(([id, passageId]) => {
            const passage = passages[passageId];

            return {
                id,
                passage_id: passageId,
                reference: passage.reference,
                hebrew: passage.words.map(([, hebrew]) => hebrew).join(' '),
                english: passage.english,
                book_slug: passage.book_slug,
                chapter: passage.chapter,
                word: passage.words.find(([wordId]) => wordId === id)?.[1],
                words: passage.words.map(([contextId, hebrew]) => ({
                    id: contextId,
                    hebrew,
                    is_match: contextId === id,
                })),
            };
        }),
        biblical_reference_count: rows.length,
        biblical_unique_location_count: new Set(rows.map(([raw]) => raw)).size,
        biblical_pagination: {
            page: biblePage,
            per_page: PER_PAGE,
            last_page: lastPage(rows.length),
        },
        biblical_references: rows
            .slice((biblePage - 1) * PER_PAGE, biblePage * PER_PAGE)
            .map(([raw, book, position, source, url]) => ({
                id: `${word.lemma_id}-${position}`,
                source: references!.sources[source],
                raw_reference: raw,
                book,
                source_position: position,
                source_url: references!.urls[url],
            })),
        sources: {
            hebrew_scripture: word.hebrew_scripture ?? chapterSource ?? null,
            english_context: word.reference,
            morphology: word.source_morphology
                ? `${manifest.morphology_base_url}${rawUrlEncode(word.hebrew)}`
                : null,
            supporting_lexicon: lemmaFile?.lemma.source_reference ?? null,
            annotation: word.annotation ?? null,
        },
    };
}

/** Mirrors HebrewTokenizer::normalize(): consonants only, no points. */
export function normalizeHebrew(text: string): string {
    return Array.from(text, (character) => character.normalize('NFKC'))
        .join('')
        .replace(/\p{Mn}+/gu, '')
        .replace(/[^א-ת]+/gu, '')
        .trim();
}

/** Mirrors ConcordanceController: substring search, at most 100 entries. */
export async function searchConcordance(query: string) {
    const search = query.trim();
    if (search === '') {
        return [];
    }

    const index = await load<ConcordanceIndex>('concordance.json');
    const needle = search.toLowerCase();
    const normalized = normalizeHebrew(search);
    const contains = (value: string | null | undefined) =>
        value !== null &&
        value !== undefined &&
        value.toLowerCase().includes(needle);
    const formMatches = (value: string | null | undefined) =>
        normalized !== '' && !!value && value.includes(normalized);

    const lemmaMatches = new Set(
        Object.entries(index.lemmas)
            .filter(
                ([, lemma]) =>
                    contains(lemma.hebrew) ||
                    formMatches(lemma.normalized) ||
                    contains(lemma.transliteration) ||
                    contains(lemma.definition) ||
                    contains(lemma.strongs_number),
            )
            .map(([id]) => Number(id)),
    );

    return index.entries
        .filter(
            (entry) =>
                entry.terms?.some(contains) ||
                entry.forms?.some(formMatches) ||
                entry.lemmas?.some((id) => lemmaMatches.has(id)),
        )
        .slice(0, 100)
        .map((entry) => {
            const lemma = entry.lemma_id ? index.lemmas[entry.lemma_id] : null;

            return {
                word_id: entry.word_id,
                hebrew: lemma ? lemma.hebrew : entry.hebrew,
                normalized: lemma ? lemma.normalized : entry.normalized,
                transliteration: entry.transliteration ?? null,
                definition: lemma
                    ? lemma.definition
                    : (entry.definition ?? null),
                strongs_number: lemma ? lemma.strongs_number : null,
                occurrence_count: entry.occurrence_count,
                match_type: entry.match_type,
            };
        });
}
