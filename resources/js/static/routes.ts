import ConcordanceIndex from '@/pages/Concordance/Index.vue';
import Home from '@/pages/Home.vue';
import ScriptureShow from '@/pages/Scripture/Show.vue';
import {
    findChapter,
    loadManifest,
    NotFoundError,
    searchConcordance,
} from './data';
import type { Resolution } from './navigation';
import PrintChapter from './pages/PrintChapter.vue';

/** Map a reader URL to the page and props the Laravel routes would render. */
export async function resolve(
    path: string,
    query: URLSearchParams,
): Promise<Resolution> {
    if (path === '/') {
        const manifest = await loadManifest();

        return {
            component: Home,
            props: {
                books: manifest.books
                    .filter((book) => book.chapters.length)
                    .map((book) => ({
                        slug: book.slug,
                        name: book.name,
                        hebrew_name: book.hebrew_name ?? null,
                        chapters: book.chapters.map(({ number }) => number),
                    })),
            },
            key: path,
        };
    }

    if (path === '/read') {
        const manifest = await loadManifest();
        const book = manifest.books.find((item) => item.chapters.length);
        if (book) {
            return {
                redirect: `/library/${book.slug}/${book.chapters[0].number}`,
            };
        }
    }

    const chapterRoute = path.match(/^\/library\/([^/]+)\/(\d+)(\/print)?$/);
    if (chapterRoute) {
        const [, slug, number, print] = chapterRoute;
        const { manifest, book, chapter } = await findChapter(
            slug,
            Number(number),
        );
        const bookProps = {
            id: book.id,
            slug: book.slug,
            name: book.name,
            hebrew_name: book.hebrew_name,
        };

        return print
            ? {
                  component: PrintChapter,
                  props: { book: bookProps, chapter },
                  key: path,
              }
            : {
                  component: ScriptureShow,
                  props: {
                      book: bookProps,
                      chapter,
                      books: manifest.books.map(({ id, slug, name }) => ({
                          id,
                          slug,
                          name,
                      })),
                      chapters: book.chapters.map(({ id, number }) => ({
                          id,
                          number,
                      })),
                  },
                  key: path,
              };
    }

    if (path === '/concordance') {
        const search = (query.get('q') ?? '').trim();

        return {
            component: ConcordanceIndex,
            props: { query: search, results: await searchConcordance(search) },
            key: path,
        };
    }

    throw new NotFoundError(path);
}
