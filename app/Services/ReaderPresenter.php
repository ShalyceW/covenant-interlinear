<?php

namespace App\Services;

use App\Models\Book;
use App\Models\Chapter;
use App\Models\HebrewWord;
use App\Models\Lemma;
use Illuminate\Support\Collection;

/**
 * Shapes public reader data. Shared by the live Inertia reader and the static
 * GitHub Pages export so both present scripture and word studies identically.
 */
class ReaderPresenter
{
    /**
     * Reader payload for a chapter whose passages.hebrewWords.lemma are loaded.
     *
     * @return array<string, mixed>
     */
    public function chapter(Chapter $chapter): array
    {
        return [
            'id' => $chapter->id,
            'number' => $chapter->number,
            'passages' => $chapter->passages->map(fn ($passage) => [
                'id' => $passage->id,
                'reference' => $passage->reference,
                'hebrew_text' => $passage->hebrew_text,
                'english_text' => $passage->english_text,
                'words' => $passage->hebrewWords->map(fn (HebrewWord $word) => [
                    'id' => $word->id,
                    'position' => $word->position,
                    'hebrew' => $word->hebrew,
                    'normalized' => $word->normalized,
                    'transliteration' => $word->transliteration,
                    'english_gloss' => $word->english_gloss,
                    'has_lemma' => $word->lemma !== null,
                ])->values()->all(),
            ])->values()->all(),
        ];
    }

    /** @return Collection<int, Book> */
    public function navigationBooks(): Collection
    {
        return Book::query()->whereHas('publishedChapters')->with(['publishedChapters:id,book_id,number'])
            ->orderBy('position')->get(['id', 'slug', 'name']);
    }

    /** @return array<string, mixed> */
    public function word(HebrewWord $word): array
    {
        return $word->only('id', 'hebrew', 'normalized', 'transliteration', 'english_gloss', 'morphology', 'enrichment');
    }

    /** @return array<string, mixed>|null */
    public function lemma(?Lemma $lemma): ?array
    {
        return $lemma?->only(
            'id', 'hebrew', 'normalized', 'transliteration', 'definition', 'alternate_definitions',
            'root', 'strongs_number', 'base_strongs_number', 'source_lexical_id',
            'lexicon_morphology', 'source_reference',
        );
    }

    /**
     * The concordance entry a word belongs to: its confirmed lemma, or else its
     * exact written (normalized) form.
     */
    public function groupKey(HebrewWord $word): string
    {
        return $word->hasConfirmedLemma() ? "lemma:{$word->lemma_id}" : "form:{$word->normalized}";
    }

    public function matchType(HebrewWord $word): string
    {
        return $word->hasConfirmedLemma()
            ? 'confirmed_lemma'
            : ($word->lemma_id === null ? 'unresolved_form' : 'exact_written_form');
    }

    /**
     * Requires passage.chapter and lemma to be loaded.
     *
     * @return array<string, string|null>
     */
    public function sources(HebrewWord $word): array
    {
        return [
            'hebrew_scripture' => data_get($word->enrichment, 'sources.hebrew_scripture') ?? $word->passage->chapter->source_url,
            'english_context' => $word->passage->reference,
            'morphology' => $this->usesSourceMorphology($word) ? $this->morphologyUrl($word->hebrew) : null,
            'supporting_lexicon' => $word->lemma?->source_reference,
            // sources.annotation is a snapshot from the last enrichment run; the gloss may have
            // been reviewed since, so prefer the gloss's current source.
            'annotation' => data_get($word->enrichment, 'gloss.source') ?? data_get($word->enrichment, 'sources.annotation'),
        ];
    }

    public function usesSourceMorphology(HebrewWord $word): bool
    {
        return data_get($word->enrichment, 'lemma.source') === 'brithamashiach-morphology';
    }

    public function morphologyBaseUrl(): string
    {
        return rtrim((string) config('services.brit_hamashiach.url'), '/').'/api/volume/morphology/';
    }

    public function morphologyUrl(string $hebrew): string
    {
        return $this->morphologyBaseUrl().rawurlencode($hebrew);
    }
}
