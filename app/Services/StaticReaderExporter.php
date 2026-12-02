<?php

namespace App\Services;

use App\Models\Book;
use App\Models\Chapter;
use App\Models\HebrewWord;
use App\Models\Lemma;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Writes the published reader corpus as static JSON for the GitHub Pages
 * reader (resources/js/static). The layout is sharded so a page only fetches
 * what it displays:
 *
 *   manifest.json                 books, chapters, shard sizes, data version
 *   chapters/{slug}/{n}.json      reader payload (ReaderPresenter::chapter)
 *   words/{id / 1000}.json        per-word study details
 *   passages/{id / 50}.json       passage context for occurrence lists
 *   groups/{id / 100}.json        concordance group occurrence lists
 *   lemmas/{id}.json              lexicon entry and Hebrew Bible references
 *   concordance.json              client-side search index
 */
class StaticReaderExporter
{
    public const WORD_SHARD = 1000;

    public const PASSAGE_SHARD = 50;

    public const GROUP_SHARD = 100;

    private const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;

    /** @var array<string, string> path relative to output => contents */
    private array $files = [];

    public function __construct(private readonly ReaderPresenter $reader) {}

    /** @return array<string, int|string> */
    public function export(string $outputPath): array
    {
        $this->files = [];
        $books = Book::query()->whereHas('publishedChapters')->with('publishedChapters')->orderBy('position')->get();
        if ($books->isEmpty()) {
            throw new RuntimeException('There are no published chapters to export.');
        }

        [$groupOf, $groupOccurrences] = $this->buildGroups();

        $words = [];
        $passages = [];
        $entries = [];
        $lemmaIds = [];
        $chapterCount = 0;
        $wordCount = 0;

        foreach ($books as $book) {
            foreach ($book->publishedChapters as $chapter) {
                $chapter->load(['passages.hebrewWords.lemma']);
                $this->put("chapters/{$book->slug}/{$chapter->number}.json", $this->reader->chapter($chapter));
                $chapterCount++;

                foreach ($chapter->passages as $passage) {
                    $passages[intdiv($passage->id, self::PASSAGE_SHARD)][$passage->id] = [
                        'reference' => $passage->reference,
                        'english' => $passage->english_text,
                        'book_slug' => $book->slug,
                        'chapter' => $chapter->number,
                        'words' => $passage->hebrewWords->reject(fn (HebrewWord $word) => $word->isLineBreak())
                            ->map(fn (HebrewWord $word) => [$word->id, $word->hebrew])->values()->all(),
                    ];

                    foreach ($passage->hebrewWords as $word) {
                        if ($word->isLineBreak()) {
                            continue;
                        }
                        $word->setRelation('passage', $passage->setRelation('chapter', $chapter));
                        $group = $groupOf[$word->id];
                        $words[intdiv($word->id, self::WORD_SHARD)][$word->id] = $this->wordDetails($word, $chapter, $group);
                        $this->addToEntry($entries, $group, $word);
                        if ($word->lemma_id !== null) {
                            $lemmaIds[$word->lemma_id] = true;
                        }
                        $wordCount++;
                    }
                }
                $chapter->unsetRelation('passages');
            }
        }

        foreach ($words as $shard => $details) {
            $this->put("words/{$shard}.json", $this->dedupeMorphology($details));
        }
        foreach ($passages as $shard => $rows) {
            $this->put("passages/{$shard}.json", $rows);
        }
        $groupShards = [];
        foreach ($groupOccurrences as $group => $occurrences) {
            $groupShards[intdiv($group, self::GROUP_SHARD)][$group] = $occurrences;
        }
        foreach ($groupShards as $shard => $rows) {
            $this->put("groups/{$shard}.json", $rows);
        }

        $lemmas = Lemma::query()->whereIn('id', array_keys($lemmaIds))->with('biblicalReferences')->orderBy('id')->get();
        foreach ($lemmas as $lemma) {
            $this->put("lemmas/{$lemma->id}.json", $this->lemmaDetails($lemma));
        }

        uasort($entries, fn (array $a, array $b): int => $a['word_id'] <=> $b['word_id']);
        $this->put('concordance.json', $this->concordance($entries, $groupOccurrences, $lemmas->keyBy('id')->all()));

        ksort($this->files);
        $version = substr(hash('sha256', implode("\0", array_map(
            fn (string $path, string $contents): string => $path."\0".$contents,
            array_keys($this->files),
            $this->files,
        ))), 0, 16);

        $this->put('manifest.json', [
            'version' => $version,
            'morphology_base_url' => $this->reader->morphologyBaseUrl(),
            'shards' => ['words' => self::WORD_SHARD, 'passages' => self::PASSAGE_SHARD, 'groups' => self::GROUP_SHARD],
            'counts' => ['books' => $books->count(), 'chapters' => $chapterCount, 'words' => $wordCount, 'lemmas' => $lemmas->count()],
            'books' => $books->map(fn (Book $book) => [
                'id' => $book->id,
                'slug' => $book->slug,
                'name' => $book->name,
                'hebrew_name' => $book->hebrew_name,
                'chapters' => $book->publishedChapters->map(fn (Chapter $chapter) => [
                    'id' => $chapter->id,
                    'number' => $chapter->number,
                    'source_url' => $chapter->source_url,
                ])->values()->all(),
            ])->values()->all(),
        ]);

        $this->write($outputPath);

        return [
            'version' => $version,
            'books' => $books->count(),
            'chapters' => $chapterCount,
            'words' => $wordCount,
            'lemmas' => $lemmas->count(),
            'files' => count($this->files),
            'bytes' => array_sum(array_map('strlen', $this->files)),
        ];
    }

    /**
     * Assign every published word to the concordance group its word study
     * shows: confirmed-lemma occurrences, or every word with the same form.
     *
     * @return array{0: array<int, int>, 1: array<int, list<array{0: int, 1: int}>>}
     */
    private function buildGroups(): array
    {
        $rows = HebrewWord::query()
            ->toBase()
            ->join('passages', 'passages.id', '=', 'hebrew_words.passage_id')
            ->join('chapters', 'chapters.id', '=', 'passages.chapter_id')
            ->whereNotNull('chapters.published_at')
            ->where('hebrew_words.hebrew', '!=', HebrewWord::LINE_BREAK)
            ->orderBy('hebrew_words.passage_id')
            ->orderBy('hebrew_words.position')
            ->select([
                'hebrew_words.id', 'hebrew_words.passage_id', 'hebrew_words.normalized',
                'hebrew_words.lemma_id', 'hebrew_words.enrichment->lemma->status as lemma_status',
            ])
            ->cursor();

        $keyOf = [];
        $byForm = [];
        $byLemma = [];
        foreach ($rows as $row) {
            $occurrence = [(int) $row->id, (int) $row->passage_id];
            $byForm[$row->normalized][] = $occurrence;
            $confirmed = $row->lemma_id !== null && $row->lemma_status === 'confirmed';
            if ($confirmed) {
                $byLemma[$row->lemma_id][] = $occurrence;
            }
            $keyOf[(int) $row->id] = $confirmed ? "lemma:{$row->lemma_id}" : "form:{$row->normalized}";
        }

        $ids = [];
        $groupOf = [];
        $occurrences = [];
        foreach ($keyOf as $wordId => $key) {
            if (! isset($ids[$key])) {
                $ids[$key] = count($ids);
                [$type, $value] = explode(':', $key, 2);
                $occurrences[$ids[$key]] = $type === 'lemma' ? $byLemma[$value] : $byForm[$value];
            }
            $groupOf[$wordId] = $ids[$key];
        }

        return [$groupOf, $occurrences];
    }

    /** @return array<string, mixed> */
    private function wordDetails(HebrewWord $word, Chapter $chapter, int $group): array
    {
        $sources = $this->reader->sources($word);

        return array_filter([
            'hebrew' => $word->hebrew,
            'normalized' => $word->normalized,
            'transliteration' => $word->transliteration,
            'english_gloss' => $word->english_gloss,
            'morphology' => $word->morphology,
            'lemma_id' => $word->lemma_id,
            'match_type' => $this->reader->matchType($word),
            'group' => $group,
            'passage_id' => $word->passage_id,
            'reference' => $sources['english_context'],
            // Derivable sources are rebuilt in the browser to keep shards small.
            'hebrew_scripture' => $sources['hebrew_scripture'] !== $chapter->source_url ? $sources['hebrew_scripture'] : null,
            'chapter_id' => $chapter->id,
            'source_morphology' => $this->reader->usesSourceMorphology($word) ?: null,
            'annotation' => $sources['annotation'],
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * @param  array<int, array<string, mixed>>  $details
     * @return array{morphology: list<mixed>, words: array<int, array<string, mixed>>}
     */
    private function dedupeMorphology(array $details): array
    {
        $table = [];
        foreach ($details as $id => $word) {
            if (isset($word['morphology'])) {
                $key = json_encode($word['morphology'], self::JSON_FLAGS);
                $table[$key] ??= count($table);
                $details[$id]['morphology'] = $table[$key];
            }
        }

        return [
            'morphology' => array_map(fn (string $json): mixed => json_decode($json, true), array_keys($table)),
            'words' => $details,
        ];
    }

    /** @param array<int, array<string, mixed>> $entries */
    private function addToEntry(array &$entries, int $group, HebrewWord $word): void
    {
        // Like ConcordanceController, the entry is presented through its
        // lowest-id word, and entries are listed in that word order.
        if (! isset($entries[$group]) || $word->id < $entries[$group]['word_id']) {
            $hasLemma = $word->hasConfirmedLemma() && $word->lemma !== null;
            $entries[$group] = [
                'word_id' => $word->id,
                'group' => $group,
                'lemma_id' => $hasLemma ? $word->lemma_id : null,
                'hebrew' => $hasLemma ? null : $word->hebrew,
                'normalized' => $hasLemma ? null : $word->normalized,
                'transliteration' => $hasLemma ? ($word->lemma->transliteration ?: $word->transliteration) : $word->transliteration,
                'definition' => $hasLemma ? null : $word->english_gloss,
                'match_type' => $this->reader->matchType($word),
                'terms' => $entries[$group]['terms'] ?? [],
                'forms' => $entries[$group]['forms'] ?? [],
                'lemmas' => $entries[$group]['lemmas'] ?? [],
            ];
        }

        foreach ([$word->hebrew, $word->transliteration, $word->english_gloss] as $term) {
            if (filled($term)) {
                $entries[$group]['terms'][$term] = true;
            }
        }
        $entries[$group]['forms'][$word->normalized] = true;
        if ($word->lemma_id !== null) {
            $entries[$group]['lemmas'][$word->lemma_id] = true;
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $entries
     * @param  array<int, list<array{0: int, 1: int}>>  $occurrences
     * @param  array<int, Lemma>  $lemmas
     * @return array<string, mixed>
     */
    private function concordance(array $entries, array $occurrences, array $lemmas): array
    {
        return [
            'lemmas' => array_map(fn (Lemma $lemma): array => [
                'hebrew' => $lemma->hebrew,
                'normalized' => $lemma->normalized,
                'transliteration' => $lemma->transliteration,
                'definition' => $lemma->definition,
                'strongs_number' => $lemma->strongs_number,
            ], $lemmas),
            'entries' => array_values(array_map(fn (array $entry): array => array_filter([
                ...$entry,
                'occurrence_count' => count($occurrences[$entry['group']]),
                'terms' => array_map('strval', array_keys($entry['terms'])),
                'forms' => array_map('strval', array_keys($entry['forms'])),
                'lemmas' => array_keys($entry['lemmas']),
            ], fn (mixed $value): bool => $value !== null && $value !== []), $entries)),
        ];
    }

    /** @return array<string, mixed> */
    private function lemmaDetails(Lemma $lemma): array
    {
        $sources = [];
        $urls = [];
        $rows = [];
        foreach ($lemma->biblicalReferences as $reference) {
            $sources[$reference->source] ??= count($sources);
            $urls[(string) $reference->source_url] ??= count($urls);
            $rows[] = [
                $reference->raw_reference,
                $reference->book,
                $reference->source_position,
                $sources[$reference->source],
                $urls[(string) $reference->source_url],
            ];
        }

        return [
            'lemma' => $this->reader->lemma($lemma),
            'biblical_references' => [
                'sources' => array_map('strval', array_keys($sources)),
                'urls' => array_map(fn (mixed $url): ?string => $url === '' ? null : (string) $url, array_keys($urls)),
                'rows' => $rows,
            ],
        ];
    }

    private function put(string $path, mixed $data): void
    {
        $this->files[$path] = json_encode($data, self::JSON_FLAGS);
    }

    /**
     * Write into a sibling directory and swap it in, so removed chapters and
     * lemmas disappear and a failed export never leaves a half-written tree.
     */
    private function write(string $outputPath): void
    {
        $outputPath = rtrim($outputPath, '/');
        if (File::isDirectory($outputPath) && ! File::isEmptyDirectory($outputPath) && ! File::exists("{$outputPath}/manifest.json")) {
            throw new RuntimeException("Refusing to replace {$outputPath}: it does not look like a static reader export.");
        }

        $staging = "{$outputPath}.tmp-".bin2hex(random_bytes(4));
        foreach ($this->files as $path => $contents) {
            File::ensureDirectoryExists(dirname("{$staging}/{$path}"));
            File::put("{$staging}/{$path}", $contents);
        }

        File::deleteDirectory($outputPath);
        File::ensureDirectoryExists(dirname($outputPath));
        File::moveDirectory($staging, $outputPath);
    }
}
