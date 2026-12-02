<?php

namespace App\Services;

use App\Models\HebrewWord;
use App\Models\Lemma;

/**
 * Dictionary links made by reviewing a word in context (scripture:lemma-import).
 *
 * A reviewed link is confirmed and enrichment re-runs keep it. The link it
 * replaced is kept under enrichment.lemma.previous so it can be inspected or
 * reverted.
 */
class LemmaReview
{
    public const SOURCE = 'claude-lexical-review';

    /** source_reference of Book of Mormon name entries, which have no Strong's number. */
    public const NAME_SOURCE = 'covenant-proper-name://';

    /** source_reference of Book of Mormon words that are not names (coins, crops, animals). */
    public const TERM_SOURCE = 'covenant-term://';

    /** Sources of earlier name entries made from config/hebrew.php local_lemmas. */
    private const LEGACY_NAME_SOURCE = 'local-config://hebrew.local_lemmas';

    /**
     * OSHB tags a word that is only a prefixed preposition with a pronoun
     * ending (לָהֶם, בָּם, מֵהֶם) with the prefix letter as its lemma and no
     * Strong's number. These are the dictionary entries for those prefixes:
     * STEPBible's extended Strong's for ב, כ and ל, and מִן for מ.
     */
    private const PREFIX_STRONGS = ['b' => 'H9003', 'k' => 'H9004', 'l' => 'H9005', 'm' => 'H4480a'];

    public function __construct(
        private readonly HebrewTokenizer $tokenizer,
        private readonly HebrewTransliterator $transliterator,
    ) {}

    /** The dictionary entry for a prefix-only source parse, or null for any other parse. */
    public static function prefixStrongs(mixed $lexicalId, mixed $strongs): ?string
    {
        if (! is_string($lexicalId) || ! is_string($strongs) || strtoupper(trim($strongs)) !== 'N/A') {
            return null;
        }

        // "c/" is a conjunction vav in front of the preposition (וּבוֹ, וְלָהֶם).
        return preg_match('#^(?:c/)?([bklm])$#', trim($lexicalId), $matches) === 1
            ? self::PREFIX_STRONGS[$matches[1]]
            : null;
    }

    public static function isReviewed(HebrewWord $word): bool
    {
        return data_get($word->enrichment, 'lemma.source') === self::SOURCE;
    }

    /** Hand-entered links that a review must not replace. */
    public static function isEditorial(HebrewWord $word): bool
    {
        return in_array(data_get($word->enrichment, 'lemma.source'), ['manual', 'editorial'], true);
    }

    /** The Book of Mormon name entry for a headword, created when missing. */
    public function nameLemma(string $hebrew, string $english): Lemma
    {
        $hebrew = $this->tokenizer->lookupForm($hebrew);
        $normalized = $this->tokenizer->normalize($hebrew);
        $existing = Lemma::query()
            ->where('normalized', $normalized)
            ->whereNull('strongs_number')
            ->whereIn('source_reference', [self::NAME_SOURCE, self::LEGACY_NAME_SOURCE])
            ->where(fn ($query) => $query
                ->where('definition', $english)
                ->orWhere('definition', $this->nameDefinition($english)))
            ->first();

        return $existing ?? Lemma::query()->create([
            'hebrew' => $hebrew,
            'normalized' => $normalized,
            'transliteration' => $this->nameTransliteration($hebrew, $english),
            'definition' => $this->nameDefinition($english),
            'source_reference' => self::NAME_SOURCE,
        ]);
    }

    /**
     * Capitalized, without an article hyphen (ha-mlekhya → Hamlekhya). A name
     * written with a maqaf keeps one hyphen per maqaf (Lehi-Nefi).
     */
    public function nameTransliteration(string $hebrew, string $english): string
    {
        $parts = str_contains($hebrew, "\u{05BE}")
            ? array_map(fn (string $part): string => $this->transliterator->transliterate($part, $english), explode("\u{05BE}", $hebrew))
            : [$this->transliterator->transliterate($hebrew, $english)];

        return implode('-', array_map(function (string $part): string {
            $part = str_replace('-', '', $part);

            return mb_strtoupper(mb_substr($part, 0, 1)).mb_substr($part, 1);
        }, $parts));
    }

    /** The entry for a Book of Mormon word that no Bible lexicon has (senine, ziff, maize). */
    public function termLemma(string $hebrew, string $english): Lemma
    {
        $hebrew = $this->tokenizer->lookupForm($hebrew);
        $definition = "Book of Mormon term: {$english}";

        return Lemma::query()->firstOrCreate(
            ['normalized' => $this->tokenizer->normalize($hebrew), 'strongs_number' => null, 'definition' => $definition],
            [
                'hebrew' => $hebrew,
                'transliteration' => str_replace('-', '', $this->transliterator->transliterate($hebrew, $english)),
                'source_reference' => self::TERM_SOURCE,
            ],
        );
    }

    public function nameDefinition(string $english): string
    {
        return "Proper name (Book of Mormon): {$english}";
    }

    /** Link a word to a dictionary entry, or unlink it when $lemma is null. */
    public function link(HebrewWord $word, ?Lemma $lemma): void
    {
        $enrichment = $word->enrichment ?? [];
        $current = (array) ($enrichment['lemma'] ?? []);
        $morphology = $word->morphology ?? [];

        if ($lemma?->id !== $word->lemma_id || blank($morphology['code'] ?? null)) {
            $parse = $lemma?->strongs_number === null ? null : $this->matchingParse($current, $lemma->strongs_number);
            unset($morphology['code'], $morphology['description'], $morphology['candidates']);
            if ($parse !== null) {
                $morphology['code'] = $parse['morphology'];
                $morphology['description'] = $parse['morphology_description'] ?? null;
                $morphology['status'] = 'confirmed';
            } elseif ($lemma !== null && $lemma->source_reference === self::NAME_SOURCE) {
                $morphology['description'] = 'Book of Mormon proper name';
                $morphology['status'] = 'confirmed';
            } else {
                // The old parse described the old entry.
                $morphology['status'] = 'unresolved';
            }
        }

        $previous = $current['previous'] ?? [
            'lemma_id' => $word->lemma_id,
            'strongs_number' => $word->lemma?->strongs_number,
            'status' => $current['status'] ?? null,
            'source' => $current['source'] ?? null,
        ];
        $enrichment['lemma'] = array_filter([
            'status' => $lemma === null ? 'unresolved' : 'confirmed',
            'source' => self::SOURCE,
            'strongs_number' => $lemma?->strongs_number,
            'candidates' => $current['candidates'] ?? null,
            'source_surface_form' => $current['source_surface_form'] ?? null,
            'previous' => $previous,
            'at' => now()->toIso8601String(),
        ], fn (mixed $value): bool => $value !== null);

        $word->forceFill([
            'lemma_id' => $lemma?->id,
            'morphology' => array_filter($morphology, fn (mixed $value): bool => $value !== null),
            'enrichment' => $enrichment,
        ])->save();
        $word->setRelation('lemma', $lemma);
    }

    /**
     * The source parse for this entry, when exactly one parse matches.
     *
     * @param  array<string, mixed>  $lemma
     * @return array<string, mixed>|null
     */
    private function matchingParse(array $lemma, string $strongs): ?array
    {
        $parses = collect((array) ($lemma['candidates'] ?? []))
            ->filter(fn (mixed $candidate): bool => is_array($candidate) && filled($candidate['morphology'] ?? null))
            ->filter(fn (array $candidate): bool => (self::prefixStrongs($candidate['lexical_id'] ?? null, $candidate['strongs_number'] ?? null)
                ?? $candidate['strongs_number'] ?? null) === $strongs)
            ->unique('morphology')
            ->values();
        // The source often adds an Aramaic reading (A...) beside the Hebrew one.
        if ($parses->count() > 1) {
            $parses = $parses->filter(fn (array $parse): bool => str_starts_with((string) $parse['morphology'], 'H'))->values();
        }

        return $parses->count() === 1 ? $parses->first() : null;
    }
}
