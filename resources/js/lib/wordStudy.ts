import type { InjectionKey } from 'vue';

/**
 * Loads one page of a word study. The Laravel reader fetches it from the
 * server; the static reader provides a loader that assembles the same shape
 * from exported JSON.
 */
export type WordStudyLoader = (
    wordId: number,
    page: number,
    biblePage: number,
) => Promise<any>;

export const wordStudyLoaderKey: InjectionKey<WordStudyLoader> =
    Symbol('wordStudyLoader');

export const fetchWordStudy: WordStudyLoader = async (
    wordId,
    page,
    biblePage,
) => {
    const parameters = new URLSearchParams({
        page: String(page),
        bible_page: String(biblePage),
    });
    const response = await fetch(
        `/word-study/${wordId}?${parameters.toString()}`,
        { headers: { Accept: 'application/json' } },
    );

    return response.ok ? await response.json() : null;
};
