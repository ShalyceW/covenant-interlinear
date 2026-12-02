<?php

use App\Models\Book;
use App\Models\HebrewWord;
use App\Models\Lemma;
use App\Services\LemmaReview;
use App\Services\ScriptureImporter;
use App\Services\WordEnrichmentService;
use Illuminate\Support\Facades\Http;

/**
 * @param  array<string, mixed>  $attributes
 */
function reviewWord(string $hebrew, ?string $gloss, array $attributes = [], string $english = 'English'): HebrewWord
{
    $book = Book::firstOrCreate(['slug' => 'alma'], ['name' => 'Alma', 'position' => 1]);
    $chapter = $book->chapters()->firstOrCreate(['number' => 1], ['source_url' => 'https://example.test/alma/1']);
    $position = $chapter->passages()->count() + 1;
    $passage = $chapter->passages()->create([
        'reference' => "Alma 1:{$position}", 'position' => $position,
        'hebrew_text' => $hebrew, 'english_text' => $english,
    ]);

    return $passage->hebrewWords()->create(array_merge([
        'position' => 1,
        'hebrew' => $hebrew,
        'normalized' => preg_replace('/[^\x{05D0}-\x{05EA}]/u', '', $hebrew),
        'english_gloss' => $gloss,
    ], $attributes));
}

function linkFile(string $contents): string
{
    $path = tempnam(sys_get_temp_dir(), 'links');
    file_put_contents($path, $contents);

    return $path;
}

test('prefix-only source parses map to the preposition entries', function () {
    expect(LemmaReview::prefixStrongs('l', 'N/A'))->toBe('H9005')
        ->and(LemmaReview::prefixStrongs('c/b', 'N/A'))->toBe('H9003')
        ->and(LemmaReview::prefixStrongs('m', 'N/A'))->toBe('H4480a')
        ->and(LemmaReview::prefixStrongs('l/7121', 'H7121'))->toBeNull()
        ->and(LemmaReview::prefixStrongs('x', 'N/A'))->toBeNull();
});

test('a preposition with a pronoun ending is linked to the preposition entry', function () {
    $lamed = Lemma::create(['hebrew' => '/ל', 'normalized' => 'ל', 'strongs_number' => 'H9005', 'definition' => 'Prefix lamed: to']);
    $word = reviewWord('לָהֶם', 'to-them', ['morphology' => ['found_in_hebrew_bible' => true]]);

    app(ScriptureImporter::class)->applyLexiconPayload($word, ['parses' => [[
        'lemma' => 'l', 'baseStrongs' => 'N/A', 'morphology' => 'HR/Sp3mp',
        'morphologyDescription' => 'Hebrew Preposition/Suffix (pronominal), 3rd person masculine plural',
    ]]]);

    expect($word->fresh()->lemma_id)->toBe($lamed->id)
        ->and(data_get($word->fresh()->morphology, 'code'))->toBe('HR/Sp3mp');
});

test('import links words, records what they replaced, and keeps editorial links', function () {
    $call = Lemma::create(['hebrew' => 'קָרָא', 'normalized' => 'קרא', 'strongs_number' => 'H7121', 'definition' => 'to call']);
    $lamed = Lemma::create(['hebrew' => '/ל', 'normalized' => 'ל', 'strongs_number' => 'H9005', 'definition' => 'Prefix lamed: to']);
    $wrong = reviewWord('לִי', 'to-me', [
        'lemma_id' => $call->id,
        'morphology' => ['code' => 'HVqv2fs', 'status' => 'confirmed'],
        'enrichment' => ['lemma' => ['status' => 'confirmed', 'source' => 'brithamashiach-morphology', 'candidates' => [
            ['lexical_id' => 'l', 'strongs_number' => 'N/A', 'morphology' => 'HR/Sp1cs', 'morphology_description' => 'Preposition, 1cs'],
            ['lexical_id' => 'l', 'strongs_number' => 'N/A', 'morphology' => 'AR/Sp1cs', 'morphology_description' => 'Aramaic preposition, 1cs'],
            ['lexical_id' => '7121', 'strongs_number' => 'H7121', 'morphology' => 'HVqv2fs', 'morphology_description' => 'Verb'],
        ]]],
    ]);
    $editorial = reviewWord('לִי', 'to-me', [
        'lemma_id' => $call->id,
        'enrichment' => ['lemma' => ['status' => 'confirmed', 'source' => 'editorial']],
    ]);
    $name = reviewWord('וְעַלְמָא', 'and-Alma');

    $this->artisan('scripture:lemma-import', ['file' => linkFile(implode("\n", [
        "{$wrong->id}\tH9005",
        "{$editorial->id}\tH9005",
        "{$name->id}\tname\tעַלְמָא\tAlma",
    ]))])->expectsOutputToContain('Linked 2 words')->assertSuccessful();

    $wrong->refresh();
    $alma = $name->fresh()->lemma;
    expect($wrong->lemma_id)->toBe($lamed->id)
        ->and(data_get($wrong->enrichment, 'lemma.source'))->toBe(LemmaReview::SOURCE)
        ->and(data_get($wrong->enrichment, 'lemma.previous.strongs_number'))->toBe('H7121')
        // The Hebrew parse is chosen over the Aramaic one.
        ->and(data_get($wrong->morphology, 'code'))->toBe('HR/Sp1cs')
        ->and($editorial->fresh()->lemma_id)->toBe($call->id)
        ->and($alma->hebrew)->toBe('עַלְמָא')
        ->and($alma->strongs_number)->toBeNull()
        ->and($alma->definition)->toBe('Proper name (Book of Mormon): Alma')
        ->and($alma->transliteration)->toStartWith('A');

    // A second name occurrence reuses the same entry.
    $again = reviewWord('עַלְמָא', 'Alma');
    $this->artisan('scripture:lemma-import', ['file' => linkFile("{$again->id}\tname\tעַלְמָא\tAlma")])->assertSuccessful();
    expect($again->fresh()->lemma_id)->toBe($alma->id);
});

test('unknown Strong\'s numbers stop the import before anything is written', function () {
    $word = reviewWord('לָהֶם', 'to-them');

    $this->artisan('scripture:lemma-import', ['file' => linkFile("{$word->id}\tH99999")])
        ->expectsOutputToContain('No dictionary entry for: H99999')
        ->assertFailed();

    expect($word->fresh()->lemma_id)->toBeNull();
});

test('enrichment keeps reviewed links and makes no placeholder entries', function () {
    Http::fake(['https://brithamashiach.org/api/volume/morphology/*' => Http::response([], 404)]);
    $god = Lemma::create(['hebrew' => 'אֵל', 'normalized' => 'אל', 'strongs_number' => 'H410', 'definition' => 'God']);
    $reviewed = reviewWord('אֵל', 'God', [
        'lemma_id' => $god->id,
        'enrichment' => ['lemma' => ['status' => 'confirmed', 'source' => LemmaReview::SOURCE]],
    ]);
    $unlinked = reviewWord('וַיִּרְעַשׁ', 'and-he-shook');
    config(['hebrew.contextual_gloss_overrides' => [$unlinked->passage->reference => ['וַיִּרְעַשׁ' => 'and-he-shook']]]);
    $lemmas = Lemma::count();

    app(WordEnrichmentService::class)->enrich($reviewed->passage->chapter);

    expect($reviewed->fresh()->lemma_id)->toBe($god->id)
        ->and(data_get($reviewed->fresh()->enrichment, 'lemma.source'))->toBe(LemmaReview::SOURCE)
        ->and($unlinked->fresh()->lemma_id)->toBeNull()
        ->and(Lemma::count())->toBe($lemmas);
});

test('a homograph of a configured name is not linked to it, and the name shares the review entry', function () {
    Http::fake(['https://brithamashiach.org/api/volume/morphology/*' => Http::response([], 404)]);
    $white = reviewWord('לָבָן', 'white', ['morphology' => ['found_in_hebrew_bible' => true]], 'a white robe');
    $laban = reviewWord('לָבָן', 'Laban', ['morphology' => ['proper_name' => true]], 'Laban was angry');
    $existing = app(LemmaReview::class)->nameLemma('לָבָן', 'Laban');

    app(WordEnrichmentService::class)->enrich($white->passage->chapter);

    expect($white->fresh()->lemma_id)->not->toBe($existing->id)
        ->and($laban->fresh()->lemma_id)->toBe($existing->id);
});

test('a longer name that ends in a configured name is not linked to it', function () {
    Http::fake(['https://brithamashiach.org/api/volume/morphology/*' => Http::response([], 404)]);
    $helaman = reviewWord('חֶלָּמָן', 'Helaman', ['morphology' => ['proper_name' => true]], 'Helaman spoke');

    app(WordEnrichmentService::class)->enrich($helaman->passage->chapter);

    expect($helaman->fresh()->lemma?->definition)->not->toBe('Laman');
});

test('the Greek lexicon imports only the requested New Testament entries', function () {
    $path = tempnam(sys_get_temp_dir(), 'tbesg');
    file_put_contents($path, implode("\n", [
        "eStrong\tdStrong\tuStrong\tGreek\tTransliteration\tMorph\tGloss\tMeaning",
        "G3137\tG3137G =\tG3137G\tΜαρία\tMaria\tN:N-F-P\tMary\t<b>Μαρία</b> Mary, the mother of Jesus",
        "G2491\tG2491G =\tG2491G\tἸωάννης\tIōannēs\tN:N-M-P\tJohn\tJohn",
    ]));

    $this->artisan('lexicon:import-tbesh', ['file' => $path, '--only' => ['G3137']])->assertSuccessful();

    $mary = Lemma::where('strongs_number', 'G3137')->first();
    expect($mary->hebrew)->toBe('Μαρία')
        ->and($mary->normalized)->toBe('Μαρία')
        ->and($mary->definition)->toBe('Μαρία Mary, the mother of Jesus')
        ->and(Lemma::where('strongs_number', 'G2491')->exists())->toBeFalse();

    $word = reviewWord('מִרְיָם', 'Mary');
    $this->artisan('scripture:lemma-import', ['file' => linkFile("{$word->id}\tG3137")])->assertSuccessful();
    expect($word->fresh()->lemma_id)->toBe($mary->id);
});

test('Book of Mormon terms get their own kind of entry, shared by every occurrence', function () {
    $one = reviewWord('סְנִין', 'a-senine');
    $two = reviewWord('וּסְנִין', 'and-a-senine-of');

    $this->artisan('scripture:lemma-import', ['file' => linkFile(implode("\n", [
        "{$one->id}\tterm\tסְנִין\tsenine",
        "{$two->id}\tterm\tסְנִין\tsenine",
    ]))])->assertSuccessful();

    expect($one->fresh()->lemma_id)->toBe($two->fresh()->lemma_id)
        ->and($one->fresh()->lemma->definition)->toBe('Book of Mormon term: senine')
        ->and($one->fresh()->lemma->strongs_number)->toBeNull();
});

test('an entry shows the ordinary sense of a word, not a person named with it', function () {
    $path = tempnam(sys_get_temp_dir(), 'tbesh');
    file_put_contents($path, implode("\n", [
        "eStrong#\tdStrong\tuStrong\tHebrew\tTransliteration\tMorph\tGloss\tMeaning",
        "H1540\tH1540G = a Name of\tH1617J\tהֶגְלָם\tga.lah\tH:V\tHeglam\tA man of the tribe of Benjamin",
        "H1540\tH1540H =\tH1540H\tגָּלָה\tga.lah\tH:V\tto reveal: reveal\t1) to uncover, remove",
        "H3290\tH3290G =\tH3290G\tיַעֲקֹב\tya.a.qov\tH:N-M-P\tJacob\tA man living at the time of the Patriarchs",
    ]));
    Lemma::create(['strongs_number' => 'H1540', 'hebrew' => 'הֶגְלָם', 'normalized' => 'הגלם', 'definition' => 'A man of the tribe of Benjamin']);

    $this->artisan('lexicon:import-tbesh', ['file' => $path, '--repair-name-senses' => true])->assertSuccessful();

    $reveal = Lemma::where('strongs_number', 'H1540')->first();
    expect($reveal->hebrew)->toBe('גָּלָה')
        ->and($reveal->definition)->toBe('1) to uncover, remove')
        // A word with no ordinary sense keeps its name.
        ->and(Lemma::where('strongs_number', 'H3290')->first()->definition)->toBe('A man living at the time of the Patriarchs');
});
